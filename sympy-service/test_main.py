import os
import time
import unittest

os.environ.setdefault("SYMPY_API_SECRET", "test-secret")

import main  # noqa: E402  (the secret must be set before main loads .env)

EXPECTED = "(x - 2)(x - 3)"


class CheckFactoredTest(unittest.TestCase):
    def test_ordinary_factor_form_is_accepted(self):
        self.assertTrue(main.check_factored("(x-2)(x-3)", EXPECTED)["is_correct"])

    def test_expanded_form_is_equivalent_but_not_factored(self):
        self.assertEqual(main.check_factored("x^2-5x+6", EXPECTED)["status"], "equivalent_not_factored")

    def test_wrong_factors_are_rejected(self):
        self.assertEqual(main.check_factored("(x-1)(x-6)", EXPECTED)["status"], "wrong")

    def test_perfect_square_is_accepted_however_it_is_written(self):
        for answer in ("(x-3)(x-3)", "(x-3)^2", main.clean_math_text("(x - 3)²")):
            with self.subTest(answer=answer):
                self.assertTrue(main.check_factored(answer, "(x - 3)(x - 3)")["is_correct"])

    def test_huge_exponent_is_refused_before_parsing(self):
        start = time.perf_counter()
        result = main.check_factored("9^9^9", EXPECTED)
        self.assertEqual(result["status"], "ignored_non_answer")
        self.assertLess(time.perf_counter() - start, 1.0)


    def test_nested_squares_are_refused_before_expanding(self):
        start = time.perf_counter()
        for depth in (4, 9):
            answer = "(" * depth + "x+1" + ")^2" * depth
            self.assertEqual(main.check_factored(answer, EXPECTED)["status"], "ignored_non_answer")
        self.assertLess(time.perf_counter() - start, 0.5)

    def test_repeated_brackets_may_still_use_powers(self):
        self.assertTrue(main.check_factored("(x-1)^2(x-2)^2", "(x-1)(x-1)(x-2)(x-2)")["is_correct"])


class PublicPagesTest(unittest.TestCase):
    def test_api_docs_are_not_public(self):
        paths = {getattr(route, "path", "") for route in main.app.routes}
        self.assertTrue({"/health", "/verify"} <= paths)
        self.assertFalse({"/docs", "/redoc", "/openapi.json"} & paths)


class GuardTest(unittest.TestCase):
    def test_small_math_passes(self):
        for text in ("(x - 2)(x - 3)", "x^2 - 5x + 6", "(x+4)**2"):
            with self.subTest(text=text):
                self.assertTrue(main.is_safe_expression(text))

    def test_risky_input_is_refused(self):
        for text in ("x^3", "2**10", "9^9^9", "123456x", "x" * 41, "__import__('os')"):
            with self.subTest(text=text):
                self.assertFalse(main.is_safe_expression(text))


class VerifyTest(unittest.TestCase):
    def request(self, student_input, form="factored_form", expected=EXPECTED, lang="id"):
        return main.VerifyRequest(
            student_input=student_input,
            expected_expr=expected,
            required_form=form,
            lang=lang,
        )

    def test_wrong_secret_is_rejected(self):
        with self.assertRaises(main.HTTPException):
            main.verify(self.request("(x-2)(x-3)"), x_api_key="wrong")

    def test_very_long_input_is_ignored(self):
        result = main.verify(self.request("1" * 500, "integers_pair"), x_api_key="test-secret")
        self.assertEqual(result["status"], "ignored_non_answer")

    def test_correct_answer_passes_end_to_end(self):
        self.assertTrue(main.verify(self.request("(x - 2)(x - 3)"), x_api_key="test-secret")["is_correct"])

    def test_english_diagnostics_across_forms(self):
        cases = [
            ("2, 3", "integers_pair", "-2, -3", "wrong", "Not quite: 2 × 3 = 6"),
            ("x^2 - 5x + 6", "factored_form", EXPECTED, "equivalent_not_factored", "not yet written as a product of two factors"),
            ("2, 5", "roots_set", "2, 3", "wrong", "Roots are not quite right"),
            ("2", "roots_set", "2, 3", "ignored_non_answer", "Enter both root values"),
            ("25", "single_value", "20", "wrong", "Not quite right: double-check"),
            ("4, 1", "quotient_remainder", "3, 2", "wrong", "integer quotient is not quite right"),
            ("please explain", "single_value", "20", "ignored_non_answer", "Ignored: not a mathematical answer."),
        ]
        for student_input, form, expected, expected_status, snippet in cases:
            with self.subTest(form=form, student_input=student_input):
                res = main.verify(self.request(student_input, form, expected, lang="en"), x_api_key="test-secret")
                self.assertEqual(res["status"], expected_status)
                self.assertIn(snippet, res["diagnostic_note"])


if __name__ == "__main__":
    unittest.main()


class ApiKeyCheckTest(unittest.TestCase):
    def test_api_key_is_compared_in_constant_time(self):
        from unittest import mock

        import hmac
        from fastapi import HTTPException

        req = main.VerifyRequest(student_input="1, 2", expected_expr="1, 2", required_form="integers_pair")
        with mock.patch("hmac.compare_digest", wraps=hmac.compare_digest) as compare:
            with self.assertRaises(HTTPException):
                main.verify(req, x_api_key="wrong")
            self.assertTrue(main.verify(req, x_api_key="test-secret")["is_correct"])
        self.assertEqual(compare.call_count, 2)


class OtherLanguagesTest(unittest.TestCase):
    FORMS = [("integers_pair", "-2, -3"), ("roots_set", "2, 3"), ("quotient_remainder", "4, 3")]

    def check(self, text, form, expected):
        req = main.VerifyRequest(student_input=text, expected_expr=expected, required_form=form)
        return main.verify(req, x_api_key="test-secret")["status"]

    def test_a_question_with_two_numbers_is_not_graded(self):
        questions = [
            "ทำไม 2 กับ 5 ไม่ได้", "ใช่ 2 กับ 5 ไหม", "tại sao 2 và 5 sai", "là 2 và 5 ạ",
            "kenapa 2 dan 5 salah", "why are 2 and 5 wrong",
        ]
        for text in questions:
            for form, expected in self.FORMS:
                with self.subTest(text=text, form=form):
                    self.assertEqual(self.check(text, form, expected), "ignored_non_answer")

    def test_and_or_between_two_numbers_stays_an_answer(self):
        for text in ["2 และ 3", "2และ3", "2 กับ 3", "x = 2 หรือ x = 3", "2 và 3", "x = 2 hoặc x = 3", "2 dan 3", "2 or 3"]:
            with self.subTest(text=text):
                self.assertEqual(self.check(text, "roots_set", "2, 3"), "correct")
