<?php

declare(strict_types=1);

namespace Tests\Unit\Enums;

use App\Enums\QaThreadStatus;
use Tests\TestCase;

class QaThreadStatusTest extends TestCase
{
    public function test_enum_values_match_filter_values(): void
    {
        $values = array_map(fn (QaThreadStatus $s) => $s->value, QaThreadStatus::cases());

        $this->assertEqualsCanonicalizing(['unresolved', 'resolved'], $values);
    }

    public function test_filter_value_can_be_converted_to_enum(): void
    {
        // 一覧の絞り込み画面の値から、そのまま Enum に変換できる
        $this->assertSame(QaThreadStatus::Open, QaThreadStatus::from('unresolved'));
        $this->assertSame(QaThreadStatus::Resolved, QaThreadStatus::from('resolved'));
    }

    public function test_japanese_labels(): void
    {
        $this->assertSame('未解決', QaThreadStatus::Open->label());
        $this->assertSame('解決済', QaThreadStatus::Resolved->label());
    }
}
