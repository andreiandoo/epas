<?php

namespace Tests\Unit;

use App\Models\Event;
use App\Models\MarketplacePayout;
use App\Services\Marketplace\OpsBoardService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Celula Decont când decontul ar ieși 0: rămâne de făcut, dar nu intră în emailuri. */
class OpsBoardDecontValueTest extends TestCase
{
    private OpsBoardService $board;

    protected function setUp(): void
    {
        parent::setUp();

        $this->board = app(OpsBoardService::class);
        foreach (['tz' => 'Europe/Bucharest', 'today' => Carbon::now('Europe/Bucharest')->startOfDay()] as $prop => $value) {
            (new \ReflectionProperty($this->board, $prop))->setValue($this->board, $value);
        }
    }

    private function decontCell(array $facts, array $payouts = []): array
    {
        $event = (new Event)->forceFill(['id' => 10]);

        return (new \ReflectionMethod($this->board, 'decontCell'))->invoke(
            $this->board,
            $event,
            true,
            false,
            collect($payouts),
            $facts + ['sold' => [], 'admins' => [], 'priced' => []],
            Carbon::now('Europe/Bucharest')->subDays(10)->startOfDay(),
        );
    }

    private function boardWith(array $cell): array
    {
        $row = ['title' => 'Eveniment', 'date_label' => 'sâm, 10 oct.', 'url' => '/e/10', 'cells' => ['decont' => $cell]];

        return ['backlog' => [$row], 'period' => [], 'upcoming' => []];
    }

    public function test_a_zero_decont_stays_to_do_but_is_not_an_alert(): void
    {
        $cell = $this->decontCell([]);

        $this->assertSame('todo', $cell['state']);
        $this->assertTrue($cell['open']);
        $this->assertFalse($cell['overdue']);
        $this->assertFalse($cell['alert']);
        $this->assertSame([], $this->board->openItems($this->boardWith($cell)));
    }

    public function test_a_decont_with_money_is_still_overdue_and_emailed(): void
    {
        Cache::put('ops-board:decont-value:10', 250.0, 600);
        $cell = $this->decontCell(['priced' => [10 => 0]]);

        $this->assertSame('overdue', $cell['state']);
        $this->assertTrue($cell['alert']);
        $this->assertCount(1, $this->board->openItems($this->boardWith($cell)));
    }

    public function test_free_tickets_left_out_of_a_paid_decont_close_the_cell(): void
    {
        $payout = (new MarketplacePayout)->forceFill([
            'id' => 1, 'event_id' => 10, 'status' => 'completed',
            'ticket_breakdown' => [['ticket_type_id' => 3, 'qty' => 5]],
        ]);
        $sold = ['sold' => [10 => [3 => 5, 4 => 2]]];

        $this->assertSame('done', $this->decontCell($sold, [$payout])['state']);

        Cache::put('ops-board:decont-value:10', 80.0, 600);
        $this->assertSame('warn', $this->decontCell($sold + ['priced' => [10 => 0]], [$payout])['state']);
    }
}
