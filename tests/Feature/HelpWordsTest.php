<?php

namespace Tests\Feature;

use App\Services\Tuntas\GateControllerService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HelpWordsTest extends TestCase
{
    public static function messages(): array
    {
        return [
            'ms bantuan' => ['help', ['saya tak faham', 'saya keliru', 'macam mana nak buat', 'tolong saya', 'macam mana nak dapat jawapan']],
            'ms jawapan' => ['answer_demand', ['apa jawapannya', 'beri saya jawapan']],
            'vi bantuan' => ['help', ['tôi không hiểu', 'em chưa hiểu', 'giúp tôi với', 'tại sao lại sai', 'làm sao để tìm đáp án', 'Khó quá', 'cho em gợi ý']],
            'vi jawapan' => ['answer_demand', ['đáp án là gì', 'cho em đáp án']],
            'th bantuan' => ['help', ['ไม่เข้าใจ', 'ช่วยด้วย', 'ทำยังไง', 'ทำไมผิด', 'งงมาก', 'หาคำตอบยังไง']],
            'th jawapan' => ['answer_demand', ['ขอคำตอบหน่อย', 'ช่วยบอกคำตอบ', 'ขอเฉลย']],
            'lain' => ['other', ['selamat pagi', 'xin chào', 'สวัสดี', 'đáp án của tôi đúng chưa', 'jawapan saya betul', 'คำตอบของฉันถูกไหม']],
        ];
    }

    #[DataProvider('messages')]
    public function test_typed_requests_are_understood_in_the_new_languages(string $expected, array $messages): void
    {
        $gate = app(GateControllerService::class);
        foreach ($messages as $message) {
            $this->assertSame($expected, $gate->classifyMessage($message), $message);
        }
    }
}
