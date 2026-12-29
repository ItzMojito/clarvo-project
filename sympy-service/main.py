import hmac
import os
import re
from pathlib import Path
from dotenv import load_dotenv
from fastapi import FastAPI, Header, HTTPException
from pydantic import BaseModel
import sympy as sp
from sympy.parsing.sympy_parser import (
    convert_xor,
    implicit_multiplication_application,
    parse_expr,
    standard_transformations,
)

# Muat .env milik Laravel di direktori induk agar SYMPY_API_SECRET selalu sinkron
load_dotenv(Path(__file__).resolve().parent.parent / ".env")

# Docs pages are off: only Laravel calls this service.
app = FastAPI(title="TUNTAS Symbolic Verifier", docs_url=None, redoc_url=None, openapi_url=None)
TRANSFORMS = standard_transformations + (
    implicit_multiplication_application,
    convert_xor,
)

# parse_expr evaluates its input, so anything that reaches it must be small and math-only:
# a single input like 9^9^9 would otherwise tie up the service computing a huge power.
MAX_RAW_LENGTH = 200
MAX_EXPR_LENGTH = 40
ALLOWED_EXPR = re.compile(r"[0-9x+\-*/^().\s]+")
BAD_EXPONENT = re.compile(r"(?:\^|\*\*)\s*+(?!2(?![\d.]))")
LONG_NUMBER = re.compile(r"\d{5,}")
# Nested squares double the degree each time: nine of them took about 2 seconds to expand.
POWER = re.compile(r"\^|\*\*")
MAX_POWERS = 3


class VerifyRequest(BaseModel):
    student_input: str
    expected_expr: str
    required_form: str  # "integers_pair" | "factored_form" | "roots_set"
    lang: str = "id"


def _t(lang: str, id_text: str, en_text: str) -> str:
    return en_text if lang == "en" else id_text


def clean_math_text(text: str) -> str:
    text = text.strip().replace("−", "-").replace("–", "-").replace("²", "^2").replace("×", "*")
    if re.search(r"=\s*0\s*$", text):
        text = re.sub(r"=\s*0\s*$", "", text).strip()
    return text


def is_non_math_sentence(text: str) -> bool:
    # Thai has no spaces between words, so its words for "and" and "or" are matched without word boundaries.
    cleaned = re.sub(r"\b(dan|and|atau|or|và|hoặc|x|sqrt)\b|และ|กับ|หรือ", " ", text, flags=re.IGNORECASE)
    # isalpha() covers every script: with a-z only, a Thai question naming two numbers was graded as an answer.
    return not text or any(a.isalpha() and b.isalpha() for a, b in zip(cleaned, cleaned[1:]))


def check_pair(raw_in: str, raw_exp: str, lang: str = "id") -> dict:
    nums_in = [int(n) for n in re.findall(r"-?\d+", raw_in)]
    nums_exp = [int(n) for n in re.findall(r"-?\d+", raw_exp)]

    if len(nums_in) != 2:
        return {
            "status": "ignored_non_answer",
            "is_correct": False,
            "diagnostic_note": _t(
                lang,
                "Masukan harus berupa tepat dua bilangan bulat.",
                "Input must contain exactly two integers.",
            ),
        }

    if sorted(nums_in) == sorted(nums_exp):
        return {
            "status": "correct",
            "is_correct": True,
            "diagnostic_note": _t(lang, "Tepat.", "Correct."),
        }

    a, b = nums_in[0], nums_in[1]
    prod_exp = nums_exp[0] * nums_exp[1]
    sum_exp = nums_exp[0] + nums_exp[1]
    return {
        "status": "wrong",
        "is_correct": False,
        "diagnostic_note": _t(
            lang,
            (
                f"Belum tepat: {a} × {b} = {a * b} dan {a} + {b} = {a + b}. "
                f"Kamu butuh hasil kali {prod_exp} dan hasil jumlah {sum_exp}."
            ),
            (
                f"Not quite: {a} × {b} = {a * b} and {a} + {b} = {a + b}. "
                f"You need a product of {prod_exp} and a sum of {sum_exp}."
            ),
        ),
    }


def is_safe_expression(text: str) -> bool:
    """True if the text is short, math-only, and has at most three exponents, all of them 2."""
    return (
        len(text) <= MAX_EXPR_LENGTH
        and ALLOWED_EXPR.fullmatch(text) is not None
        and not BAD_EXPONENT.search(text)
        and not LONG_NUMBER.search(text)
        and len(POWER.findall(text)) <= MAX_POWERS
    )


def is_factored(expr: sp.Expr, x: sp.Symbol) -> bool:
    """True for a product of linear factors in x, including a square such as (x - 3)^2."""
    if isinstance(expr, sp.Pow):
        factors = [expr.base]
    elif isinstance(expr, sp.Mul):
        factors = [f.base if isinstance(f, sp.Pow) else f for f in expr.args if f.has(x)]
    else:
        return False
    return bool(factors) and all(sp.degree(f, x) == 1 for f in factors)


def check_factored(raw_in: str, raw_exp: str, lang: str = "id") -> dict:
    if not is_safe_expression(raw_in):
        return {
            "status": "ignored_non_answer",
            "is_correct": False,
            "diagnostic_note": _t(
                lang,
                "Tulis bentuk faktor dengan angka kecil dan pangkat 2 saja, misalnya (x - a)(x - b).",
                "Write the factored form using small numbers and power 2 only, such as (x - a)(x - b).",
            ),
        }

    x = sp.Symbol("x")
    # evaluate=False keeps (x - 3)(x - 3) as two brackets instead of folding it into a power.
    expr_in = parse_expr(raw_in, local_dict={"x": x}, transformations=TRANSFORMS, evaluate=False)
    expr_exp = parse_expr(raw_exp, local_dict={"x": x}, transformations=TRANSFORMS, evaluate=False)

    if sp.expand(expr_in - expr_exp) != 0:
        return {
            "status": "wrong",
            "is_correct": False,
            "diagnostic_note": _t(
                lang,
                "Ekspresi belum ekuivalen dengan bentuk kuadrat pada soal.",
                "Expression is not yet equivalent to the quadratic in the problem.",
            ),
        }

    if not is_factored(expr_in, x):
        return {
            "status": "equivalent_not_factored",
            "is_correct": False,
            "diagnostic_note": _t(
                lang,
                "Ekspresi ekuivalen, tetapi belum ditulis sebagai perkalian dua faktor.",
                "Expression is equivalent, but not yet written as a product of two factors.",
            ),
        }

    return {
        "status": "equivalent_and_factored",
        "is_correct": True,
        "diagnostic_note": _t(
            lang,
            "Ekspresi ekuivalen dan sudah dalam bentuk faktor.",
            "Expression is equivalent and already in factored form.",
        ),
    }


def check_roots(raw_in: str, raw_exp: str, lang: str = "id") -> dict:
    roots_in = sorted([sp.Rational(n) for n in re.findall(r"-?\d+(?:/\d+)?", raw_in)])
    roots_exp = sorted([sp.Rational(n) for n in re.findall(r"-?\d+(?:/\d+)?", raw_exp)])

    if len(roots_in) != len(roots_exp):
        return {
            "status": "ignored_non_answer",
            "is_correct": False,
            "diagnostic_note": _t(
                lang,
                "Masukkan kedua nilai akar persamaan.",
                "Enter both root values of the equation.",
            ),
        }

    if roots_in == roots_exp:
        return {
            "status": "correct",
            "is_correct": True,
            "diagnostic_note": _t(
                lang,
                "Kedua akar persamaan sudah tepat.",
                "Both roots of the equation are correct.",
            ),
        }

    return {
        "status": "wrong",
        "is_correct": False,
        "diagnostic_note": _t(
            lang,
            "Nilai akar belum tepat. Cek nilai x yang membuat masing-masing kurung bernilai 0.",
            "Roots are not quite right. Check the x values that make each bracket equal 0.",
        ),
    }


SINGLE_VAL_RE = re.compile(
    r"^(?:-?\d+(?:\.\d+)?(?:/-?\d+(?:\.\d+)?)?|(?:\d+\s*\*?\s*)?sqrt\(\s*\d+\s*\))$"
)


def parse_numeric_expr(text: str) -> sp.Expr:
    cleaned = text.strip()
    if re.fullmatch(r"-?\d+,\d+", cleaned):
        cleaned = cleaned.replace(",", ".")
    cleaned = re.sub(r"\s*/\s*", "/", cleaned)
    cleaned = re.sub(r"(\d)\s*sqrt\(", r"\1*sqrt(", cleaned)
    if re.fullmatch(r"-?\d+\.\d+", cleaned):
        return sp.Rational(cleaned)
    return parse_expr(cleaned, local_dict={"sqrt": sp.sqrt}, evaluate=True)


def check_single_value(raw_in: str, raw_exp: str, lang: str = "id") -> dict:
    val_in_str = re.sub(r"^[a-zA-Z]\s*=\s*", "", raw_in.strip())
    if re.fullmatch(r"-?\d+,\d+", val_in_str):
        val_in_str = val_in_str.replace(",", ".")
    val_in_str = re.sub(r"\s*/\s*", "/", val_in_str)

    if len(val_in_str) > MAX_EXPR_LENGTH or not SINGLE_VAL_RE.fullmatch(val_in_str):
        return {
            "status": "ignored_non_answer",
            "is_correct": False,
            "diagnostic_note": _t(
                lang,
                "Masukkan satu nilai angka (misal 8, -3, 12.5, atau 3/2).",
                "Enter a single numeric value (e.g. 8, -3, 12.5, or 3/2).",
            ),
        }

    try:
        expr_in = parse_numeric_expr(val_in_str)
        expr_exp = parse_numeric_expr(raw_exp)
        if expr_in in (sp.zoo, sp.oo, -sp.oo, sp.nan):
            return {
                "status": "ignored_non_answer",
                "is_correct": False,
                "diagnostic_note": _t(
                    lang,
                    "Pembagi tidak boleh bernilai nol.",
                    "Divisor cannot be zero.",
                ),
            }
        if sp.simplify(expr_in - expr_exp) == 0:
            return {
                "status": "correct",
                "is_correct": True,
                "diagnostic_note": _t(lang, "Tepat.", "Correct."),
            }
    except Exception:
        return {
            "status": "ignored_non_answer",
            "is_correct": False,
            "diagnostic_note": _t(
                lang,
                "Masukkan satu nilai angka yang valid.",
                "Enter a valid numeric value.",
            ),
        }

    return {
        "status": "wrong",
        "is_correct": False,
        "diagnostic_note": _t(
            lang,
            "Belum tepat: periksa kembali langkah hitungannya.",
            "Not quite right: double-check your calculation steps.",
        ),
    }


def check_quotient_remainder(raw_in: str, raw_exp: str, lang: str = "id") -> dict:
    nums_in = [int(n) for n in re.findall(r"-?\d+", raw_in)]
    nums_exp = [int(n) for n in re.findall(r"-?\d+", raw_exp)]

    if len(nums_in) == 1 and len(nums_exp) == 2 and nums_exp[1] == 0 and nums_in[0] == nums_exp[0]:
        return {
            "status": "correct",
            "is_correct": True,
            "diagnostic_note": _t(
                lang,
                "Tepat (pembagian habis tanpa sisa).",
                "Correct (exact division with zero remainder).",
            ),
        }

    if len(nums_in) != 2:
        return {
            "status": "ignored_non_answer",
            "is_correct": False,
            "diagnostic_note": _t(
                lang,
                "Masukan harus berupa hasil bagi dan sisa (format: hasil_bagi, sisa).",
                "Input must include quotient and remainder (format: quotient, remainder).",
            ),
        }

    if nums_in == nums_exp:
        return {
            "status": "correct",
            "is_correct": True,
            "diagnostic_note": _t(
                lang,
                "Hasil bagi dan sisa pembagian sudah tepat.",
                "Both the quotient and remainder are correct.",
            ),
        }

    if nums_in[0] != nums_exp[0]:
        note = _t(
            lang,
            "Hasil bagi bulatnya masih belum pas. Cek berapa kali pembagi masuk utuh ke bilangan awal.",
            "The integer quotient is not quite right. Check how many full times the divisor fits into the dividend.",
        )
    else:
        note = _t(
            lang,
            "Hasil bagi bulatnya sudah tepat, tetapi sisanya belum cocok. Hitung selisihnya kembali.",
            "The integer quotient is right, but the remainder does not match. Recalculate the difference.",
        )

    return {
        "status": "wrong",
        "is_correct": False,
        "diagnostic_note": note,
    }


@app.get("/")
@app.get("/health")
def health():
    return {"status": "ok", "service": "clarvo-sympy"}


@app.post("/verify")
def verify(req: VerifyRequest, x_api_key: str = Header(default="")):
    secret = os.getenv("SYMPY_API_SECRET", "")
    # compare_digest: waktu perbandingan tidak membocorkan berapa karakter kunci yang sudah benar.
    if not secret or not hmac.compare_digest(x_api_key.encode(), secret.encode()):
        raise HTTPException(status_code=401, detail="Unauthorized")

    raw_in = clean_math_text(req.student_input)
    raw_exp = clean_math_text(req.expected_expr)
    lang = "en" if req.lang == "en" else "id"

    if len(raw_in) > MAX_RAW_LENGTH or is_non_math_sentence(raw_in):
        return {
            "status": "ignored_non_answer",
            "is_correct": False,
            "diagnostic_note": _t(
                lang,
                "Diabaikan: bukan jawaban matematika.",
                "Ignored: not a mathematical answer.",
            ),
        }

    try:
        if req.required_form == "integers_pair":
            return check_pair(raw_in, raw_exp, lang)
        if req.required_form == "factored_form":
            return check_factored(raw_in, raw_exp, lang)
        if req.required_form == "roots_set":
            return check_roots(raw_in, raw_exp, lang)
        if req.required_form == "single_value":
            return check_single_value(raw_in, raw_exp, lang)
        if req.required_form == "quotient_remainder":
            return check_quotient_remainder(raw_in, raw_exp, lang)
        return {
            "status": "ignored_non_answer",
            "is_correct": False,
            "diagnostic_note": _t(
                lang,
                "Format verifikasi tidak dikenali.",
                "Unrecognized verification format.",
            ),
        }
    except Exception:
        return {
            "status": "ignored_non_answer",
            "is_correct": False,
            "diagnostic_note": _t(
                lang,
                "Ekspresi matematika tidak dapat dibaca.",
                "Mathematical expression could not be parsed.",
            ),
        }
