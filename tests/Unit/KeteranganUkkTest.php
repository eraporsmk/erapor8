<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class KeteranganUkkTest extends TestCase
{
    public function test_semester_20252_and_above_uses_80_threshold_with_two_categories(): void
    {
        $this->assertSame('Kompeten', keterangan_ukk(80, 'ID', 20252));
        $this->assertSame('Kompeten', keterangan_ukk(95, 'ID', 20252));
        $this->assertSame('Kompeten', keterangan_ukk(100, 'ID', 20261));

        $this->assertSame('Belum Kompeten', keterangan_ukk(79, 'ID', 20252));
        $this->assertSame('Belum Kompeten', keterangan_ukk(75, 'ID', 20252));
        $this->assertSame('Belum Kompeten', keterangan_ukk(70, 'ID', 20252));
        $this->assertSame('Belum Kompeten', keterangan_ukk(0, 'ID', 20252));

        $this->assertSame('Competent', keterangan_ukk(80, 'EN', 20252));
        $this->assertSame('Competent', keterangan_ukk(100, 'EN', 20261));
        $this->assertSame('Not Yet Competent', keterangan_ukk(79, 'EN', 20252));
        $this->assertSame('Not Yet Competent', keterangan_ukk(0, 'EN', 20252));
    }

    public function test_empty_values_return_empty_string_while_zero_is_evaluated(): void
    {
        $this->assertSame('', keterangan_ukk(null, 'ID', 20252));
        $this->assertSame('', keterangan_ukk('', 'ID', 20252));
        $this->assertSame('', keterangan_ukk(null, 'EN', 20252));
        $this->assertSame('', keterangan_ukk('', 'EN', 20252));
    }

    public function test_semester_20251_preserves_four_tier_predicates(): void
    {
        $this->assertSame('Sangat Kompeten', keterangan_ukk(90, 'ID', 20251));
        $this->assertSame('Kompeten', keterangan_ukk(75, 'ID', 20251));
        $this->assertSame('Cukup Kompeten', keterangan_ukk(61, 'ID', 20251));
        $this->assertSame('Belum Kompeten', keterangan_ukk(60, 'ID', 20251));

        $this->assertSame('Highly Competent', keterangan_ukk(90, 'EN', 20251));
        $this->assertSame('Competent', keterangan_ukk(75, 'EN', 20251));
        $this->assertSame('Fairly Competent', keterangan_ukk(61, 'EN', 20251));
        $this->assertSame('Not Yet Competent', keterangan_ukk(60, 'EN', 20251));
    }

    public function test_semester_before_20251_preserves_70_threshold(): void
    {
        $this->assertSame('Kompeten', keterangan_ukk(70, 'ID', 20242));
        $this->assertSame('Kompeten', keterangan_ukk(79, 'ID', 20242));
        $this->assertSame('Belum Kompeten', keterangan_ukk(69, 'ID', 20242));

        $this->assertSame('Competent', keterangan_ukk(70, 'EN', 20242));
        $this->assertSame('Not Yet Competent', keterangan_ukk(69, 'EN', 20242));
    }
}
