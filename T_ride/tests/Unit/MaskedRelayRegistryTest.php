<?php

namespace Tests\Unit;

use App\Services\MaskedRelayRegistryService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MaskedRelayRegistryTest extends TestCase
{
    private MaskedRelayRegistryService $registry;

    protected function setUp(): void
    {
        parent::setUp();

        // Isolated cache: no production cache or database access.
        config(['cache.default' => 'array']);
        Cache::purge('array');

        $this->registry = app(MaskedRelayRegistryService::class);
    }

    protected function tearDown(): void
    {
        Cache::purge('array');
        parent::tearDown();
    }

    private function reserve(
        int $ride = 999991,
        string $number = '+12025550199'
    ): bool {
        return $this->registry->reserve(
            $ride,
            999992,
            999993,
            $number
        );
    }

    #[Test]
    public function reservation_succeeds(): void
    {
        $this->assertTrue($this->reserve());
    }

    #[Test]
    public function duplicate_ride_is_rejected(): void
    {
        $this->assertTrue($this->reserve());

        $this->assertFalse(
            $this->reserve(999991, '+12025550198')
        );
    }

    #[Test]
    public function duplicate_relay_is_rejected(): void
    {
        $this->assertTrue($this->reserve());

        $this->assertFalse(
            $this->reserve(999994, '+12025550199')
        );
    }

    #[Test]
    public function lookup_works_in_both_directions(): void
    {
        $this->assertTrue($this->reserve());

        $byRide = $this->registry->findByRide(999991);
        $byRelay = $this->registry->findByRelay(
            '+12025550199'
        );

        $this->assertSame(999991, $byRide['ride_id'] ?? null);
        $this->assertSame(999991, $byRelay['ride_id'] ?? null);
    }

    #[Test]
    public function release_removes_both_entries(): void
    {
        $this->assertTrue($this->reserve());

        $this->assertTrue($this->registry->release(999991));

        $this->assertNull(
            $this->registry->findByRide(999991)
        );

        $this->assertNull(
            $this->registry->findByRelay('+12025550199')
        );
    }

    #[Test]
    public function relay_can_be_reused_after_release(): void
    {
        $this->assertTrue($this->reserve());
        $this->assertTrue($this->registry->release(999991));

        $this->assertTrue(
            $this->reserve(999994, '+12025550199')
        );
    }
}
