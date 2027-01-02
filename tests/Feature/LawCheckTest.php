<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Law;
use App\Models\User;
use App\Support\LawCheck;
use App\Support\LawLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The check of the law library against the publishers' websites. No website is asked here: every answer is made up.
 */
class LawCheckTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/laws-'.uniqid());
        File::ensureDirectoryExists($this->dir);
        config(['assistant.laws_dir' => $this->dir, 'assistant.law_check_pause' => 0]);
        LawCheck::forget();
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        LawCheck::forget();
        parent::tearDown();
    }

    /** Writes an invented law into the folder the library is filled from. */
    private function law(string $slug, string $place = 'Federal', string $text = 'A sample provision.'): void
    {
        file_put_contents($this->dir.'/'.$slug.'.json.gz', gzencode(json_encode([
            'slug' => $slug, 'title' => ucwords(str_replace('-', ' ', $slug)), 'number' => 'Act 9001', 'kind' => 'Act', 'place' => $place, 'unit' => 'section',
            'language' => 'en', 'as_at' => '2026-06-01', 'edition' => 'Sample edition', 'source' => 'Sample source', 'source_file' => $slug.'.pdf', 'fetched_on' => '2027-01-01',
            'sections' => [['n' => '1', 'h' => 'Sample', 'part' => '', 'page' => 1, 'text' => $text]],
        ])));
    }

    private function sources(array $sources): void
    {
        file_put_contents($this->dir.'/sources.json', json_encode($sources));
        LawCheck::forget();
    }

    /** Runs a check to its end. */
    private function check(): array
    {
        LawCheck::start();
        for ($i = 0; $i < 50 && LawCheck::running(); $i++) {
            LawCheck::step(1);
        }
        $this->assertFalse(LawCheck::running());

        return LawCheck::progress();
    }

    public function test_a_check_tells_an_unchanged_file_from_a_replaced_one_and_from_one_it_could_not_reach(): void
    {
        foreach (['sample-sales-act', 'sample-hire-act', 'sample-gone-act', 'sample-down-act', 'sample-loose-act'] as $slug) {
            $this->law($slug);
        }
        LawLibrary::import();
        $at = fn (string $slug) => 'https://lom.agc.gov.my/files/'.$slug.'.pdf';
        $this->sources([
            'sample-sales-act' => ['host' => 'lom.agc.gov.my', 'file' => $at('sample-sales-act'), 'bytes' => 1000],
            'sample-hire-act' => ['host' => 'lom.agc.gov.my', 'file' => $at('sample-hire-act'), 'bytes' => 1000],
            'sample-gone-act' => ['host' => 'lom.agc.gov.my', 'file' => $at('sample-gone-act'), 'bytes' => 1000],
            'sample-down-act' => ['host' => 'lom.agc.gov.my', 'file' => $at('sample-down-act'), 'bytes' => 1000],
        ]);
        Http::fake([
            $at('sample-sales-act') => Http::response('', 200, ['Content-Length' => '1000', 'Last-Modified' => 'Mon, 06 Nov 2023 10:06:47 GMT']),
            $at('sample-hire-act') => Http::response('', 200, ['Content-Length' => '1500', 'Last-Modified' => 'Fri, 01 Jan 2027 08:00:00 GMT']),
            $at('sample-gone-act') => Http::response('', 404),
            $at('sample-down-act') => Http::response('', 503),
        ]);

        $found = $this->check();

        $this->assertSame(['at', 'by', 'total', 'same', 'changed', 'unknown'], array_keys($found['last']));
        $this->assertSame([5, 1, 2, 2], [$found['last']['total'], $found['last']['same'], $found['last']['changed'], $found['last']['unknown']]);
        $this->assertSame('same', Law::where('slug', 'sample-sales-act')->value('check_state'));
        $hire = Law::where('slug', 'sample-hire-act')->first();
        $this->assertSame('changed', $hire->check_state);
        $this->assertStringContainsString('1,500 bytes now and was 1,000', $hire->check_note);
        $this->assertStringContainsString('may be out of date', $hire->asAt());
        $this->assertSame('changed', Law::where('slug', 'sample-gone-act')->value('check_state'));
        $this->assertSame('unknown', Law::where('slug', 'sample-down-act')->value('check_state'));
        $this->assertStringContainsString('No address at the publisher', Law::where('slug', 'sample-loose-act')->value('check_note'));
        $this->assertSame(['sample-gone-act', 'sample-hire-act'], array_column($found['changed'], 'slug'));

        // Only the size and date of a file are asked for, never the file, and the firm is not named.
        Http::assertSent(fn (Request $r) => $r->method() === 'HEAD' && $r->header('User-Agent')[0] === LawCheck::AGENT);
        Http::assertNotSent(fn (Request $r) => $r->method() !== 'HEAD');
        $this->assertSame('Automatic', ActivityLog::where('action', 'Checked the law library against the publishers')->value('who'));

        // A later check that cannot reach the publisher leaves a law marked changed as it is.
        Http::fake(fn () => Http::response('', 503));
        $this->check();
        $this->assertSame('changed', Law::where('slug', 'sample-gone-act')->value('check_state'));

        // A new text of the law, brought in with an update, has not been checked yet.
        $this->law('sample-hire-act', 'Federal', 'The provision as amended.');
        LawLibrary::import();
        $this->assertNull(Law::where('slug', 'sample-hire-act')->value('check_state'));
    }

    public function test_a_file_the_publisher_replaced_under_the_same_size_is_told_by_its_date(): void
    {
        $this->law('sample-sales-act');
        LawLibrary::import();
        $this->sources(['sample-sales-act' => ['host' => 'lom.agc.gov.my', 'file' => 'https://lom.agc.gov.my/files/a.pdf', 'bytes' => 1000]]);

        Http::fake(['*' => Http::response('', 200, ['Content-Length' => '1000', 'Last-Modified' => 'Mon, 06 Nov 2023 10:06:47 GMT'])]);
        $this->check();
        $this->assertSame('same', Law::first()->check_state);

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 200, ['Content-Length' => '1000', 'Last-Modified' => 'Tue, 02 Feb 2027 09:00:00 GMT'])]);
        $this->check();
        $this->assertSame('changed', Law::first()->check_state);
        $this->assertStringContainsString('02 Feb 2027', Law::first()->check_note);

        // Someone compares the texts, finds the library's still right and clears the mark: the next check compares with the file as it is now.
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs(User::factory()->create())->postJson('/laws-check/clear/sample-sales-act')->assertForbidden();
        $this->actingAs($admin)->postJson('/laws-check/clear/sample-sales-act')->assertOk()->assertJson(['changed' => []]);
        $this->postJson('/laws-check/clear/sample-sales-act')->assertStatus(422);
        $this->assertStringNotContainsString('out of date', Law::first()->asAt());
        $this->check();
        $this->assertSame('same', Law::first()->check_state);
    }

    public function test_a_cleared_mark_on_a_file_that_is_gone_or_off_the_list_does_not_come_back(): void
    {
        $this->law('sample-gone-act');
        $this->law('sample-land-ordinance', 'Sarawak');
        $this->law('sample-trade-ordinance', 'Sarawak');
        LawLibrary::import();
        $this->sources([
            'sample-gone-act' => ['host' => 'lom.agc.gov.my', 'file' => 'https://lom.agc.gov.my/files/gone.pdf', 'bytes' => 1000],
            'sample-land-ordinance' => ['host' => 'lawnet.sarawak.gov.my', 'file' => 'https://lawnet.sarawak.gov.my/lawnet_file/Ordinance/ORD_Land.pdf', 'bytes' => 2000],
            'sample-trade-ordinance' => ['host' => 'lawnet.sarawak.gov.my', 'file' => 'https://lawnet.sarawak.gov.my/lawnet_file/Ordinance/ORD_Trade.pdf', 'bytes' => 2000],
        ]);
        Http::fake([
            'https://lom.agc.gov.my/files/gone.pdf' => Http::response('', 404),
            'https://lawnet.sarawak.gov.my/lawnet/Law/*sr=0' => Http::response('<a href="../../lawnet_file/Ordinance/ORD_Land.pdf">Text</a>'),
            'https://lawnet.sarawak.gov.my/lawnet/Law/*' => Http::response('<p>No record.</p>'),
            'https://lawnet.sarawak.gov.my/lawnet_file/*' => Http::response('', 200, ['Content-Length' => '2000']),
        ]);

        $this->check();
        $this->assertSame(['changed', 'same', 'changed'], Law::orderBy('slug')->pluck('check_state')->all());

        LawCheck::clear(Law::where('slug', 'sample-gone-act')->first());
        LawCheck::clear(Law::where('slug', 'sample-trade-ordinance')->first());
        $this->check();

        $this->assertSame(['unknown', 'same', 'same'], Law::orderBy('slug')->pluck('check_state')->all());
        $this->assertStringContainsString('cannot be checked', Law::where('slug', 'sample-gone-act')->value('check_note'));
    }

    public function test_a_sarawak_law_is_looked_for_in_every_page_of_the_publishers_list(): void
    {
        foreach (['sample-land-ordinance', 'sample-trade-ordinance', 'sample-water-ordinance'] as $slug) {
            $this->law($slug, 'Sarawak');
        }
        LawLibrary::import();
        $file = fn (string $name) => 'https://lawnet.sarawak.gov.my/lawnet_file/Ordinance/'.rawurlencode($name);
        $this->sources([
            'sample-land-ordinance' => ['host' => 'lawnet.sarawak.gov.my', 'file' => $file('ORD_Land Sample 2024.pdf'), 'bytes' => 2000],
            'sample-trade-ordinance' => ['host' => 'lawnet.sarawak.gov.my', 'file' => $file('ORD_Trade Sample 2020.pdf'), 'bytes' => 3000],
            'sample-water-ordinance' => ['host' => 'lawnet.sarawak.gov.my', 'file' => $file('ORD_Water Sample 2019.pdf'), 'bytes' => 2000],
        ]);
        $link = fn (string $name) => '<a href="../../lawnet_file/Ordinance/'.$name.'" target="_new">Text</a><a href="../../lawnet_file/Subsidiary/SUB_Rules.pdf">Rules</a>';
        Http::fake([
            'https://lawnet.sarawak.gov.my/lawnet/Law/TLnetPublishedOrdList.jsp?LTyp=All&sr=0' => Http::response($link('ORD_Land Sample 2024.pdf').$link('ORD_Trade Sample 2026.pdf')),
            // The second page of the list holds the third law: a law is not called changed because it is not on the first.
            'https://lawnet.sarawak.gov.my/lawnet/Law/TLnetPublishedOrdList.jsp?LTyp=All&sr=20' => Http::response($link('ORD_Water Sample 2019.pdf')),
            'https://lawnet.sarawak.gov.my/lawnet/Law/TLnetPublishedOrdList.jsp?LTyp=All&sr=40' => Http::response('<p>No record.</p>'),
            'https://lawnet.sarawak.gov.my/lawnet_file/*' => Http::response('', 200, ['Content-Length' => '2000']),
        ]);

        $this->check();

        $this->assertSame('same', Law::where('slug', 'sample-land-ordinance')->value('check_state'));
        $this->assertSame('same', Law::where('slug', 'sample-water-ordinance')->value('check_state'));
        $trade = Law::where('slug', 'sample-trade-ordinance')->first();
        $this->assertSame('changed', $trade->check_state);
        $this->assertStringContainsString('no longer lists the file', $trade->check_note);
        // Three pages of the list, and the two files the list still names.
        Http::assertSentCount(5);
    }

    public function test_a_sarawak_list_that_names_few_of_the_librarys_files_is_not_relied_on(): void
    {
        foreach (['sample-land-ordinance', 'sample-trade-ordinance', 'sample-water-ordinance'] as $slug) {
            $this->law($slug, 'Sarawak');
        }
        LawLibrary::import();
        $this->sources(collect(['sample-land-ordinance', 'sample-trade-ordinance', 'sample-water-ordinance'])->mapWithKeys(fn (string $slug) => [$slug => [
            'host' => 'lawnet.sarawak.gov.my', 'file' => 'https://lawnet.sarawak.gov.my/lawnet_file/Ordinance/'.$slug.'.pdf', 'bytes' => 2000,
        ]])->all());
        Http::fake([
            // The website's list has changed its form, or shows one page only.
            'https://lawnet.sarawak.gov.my/lawnet/Law/*sr=0' => Http::response('<a href="../../lawnet_file/Ordinance/sample-land-ordinance.pdf">Text</a>'),
            'https://lawnet.sarawak.gov.my/lawnet/Law/*' => Http::response('<p>No record.</p>'),
            'https://lawnet.sarawak.gov.my/lawnet_file/*' => Http::response('', 200, ['Content-Length' => '2000']),
        ]);

        $found = $this->check();

        $this->assertSame([3, 0], [$found['last']['same'], $found['last']['changed']]);
    }

    public function test_a_sabah_law_is_checked_through_its_page_at_the_publisher(): void
    {
        $this->law('sample-order-ordinance', 'Sabah');
        $this->law('sample-forest-enactment', 'Sabah');
        LawLibrary::import();
        $this->sources([
            'sample-order-ordinance' => ['host' => 'sagc.sabah.gov.my', 'page' => 'https://sagc.sabah.gov.my/?q=en/content/sample-order-ordinance', 'bytes' => 4000],
            'sample-forest-enactment' => ['host' => 'sagc.sabah.gov.my', 'page' => 'https://sagc.sabah.gov.my/?q=en/content/sample-forest-enactment', 'file' => 'https://sagc.sabah.gov.my/sites/default/files/law/SampleForest2019.pdf', 'bytes' => 5000],
        ]);
        Http::fake([
            'https://sagc.sabah.gov.my/?q=en/content/sample-order-ordinance' => Http::response('<a href="https://sagc.sabah.gov.my/sites/default/files/law/SampleOrder1961.pdf">Download</a>'),
            'https://sagc.sabah.gov.my/?q=en/content/sample-forest-enactment' => Http::response('<a href="https://sagc.sabah.gov.my/sites/default/files/law/SampleForest2026.pdf">Download</a>'),
            'https://sagc.sabah.gov.my/sites/default/files/law/SampleOrder1961.pdf' => Http::response('', 200, ['Content-Length' => '4000', 'Last-Modified' => 'Tue, 19 Mar 2019 08:51:11 GMT']),
        ]);

        $this->check();

        $order = Law::where('slug', 'sample-order-ordinance')->first();
        $this->assertSame('same', $order->check_state);
        $this->assertSame('https://sagc.sabah.gov.my/sites/default/files/law/SampleOrder1961.pdf', $order->check_base['file']);
        $forest = Law::where('slug', 'sample-forest-enactment')->first();
        $this->assertSame('changed', $forest->check_state);
        $this->assertStringContainsString('now links another file, “SampleForest2026.pdf”', $forest->check_note);

        // The next check sees the page link another file than the one it saw before.
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake([
            'https://sagc.sabah.gov.my/?q=en/content/sample-order-ordinance' => Http::response('<a href="/sites/default/files/law/SampleOrder2027.pdf">Download</a><a href="https://sagc.sabah.gov.my/sites/default/files/law/SampleOrder2027.pdf">Download</a>'),
            'https://sagc.sabah.gov.my/?q=en/content/sample-forest-enactment' => Http::response('', 500),
        ]);
        $this->check();
        $this->assertSame('changed', Law::where('slug', 'sample-order-ordinance')->value('check_state'));
        $this->assertSame('changed', Law::where('slug', 'sample-forest-enactment')->value('check_state'));
    }

    public function test_the_people_who_look_after_the_settings_start_a_check_and_watch_it(): void
    {
        $this->law('sample-sales-act');
        $this->law('sample-hire-act');
        $this->sources([
            'sample-sales-act' => ['host' => 'lom.agc.gov.my', 'file' => 'https://lom.agc.gov.my/files/a.pdf', 'page' => 'https://lom.agc.gov.my/act-detail.php?act=9001', 'bytes' => 1000],
            'sample-hire-act' => ['host' => 'lom.agc.gov.my', 'file' => 'https://lom.agc.gov.my/files/b.pdf', 'bytes' => 1000],
        ]);
        Http::fake([
            'https://lom.agc.gov.my/files/a.pdf' => Http::response('', 200, ['Content-Length' => '900']),
            'https://lom.agc.gov.my/files/b.pdf' => Http::response('', 200, ['Content-Length' => '1000']),
        ]);
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Sample Admin']);

        $this->actingAs(User::factory()->create())->postJson('/laws-check')->assertForbidden();
        $this->actingAs($admin)->postJson('/laws-check')->assertStatus(422);
        $this->getJson('/laws-check')->assertOk()->assertJson(['status' => 'idle', 'waiting' => 2, 'every' => 'month', 'last' => null]);

        $this->postJson('/laws/import')->assertOk();
        $this->postJson('/laws-check')->assertOk()->assertJson(['status' => 'running', 'total' => 2, 'done' => 1, 'by' => 'Sample Admin']);
        $this->postJson('/laws-check/step')->assertOk()->assertJson(['status' => 'running', 'done' => 2]);
        $this->postJson('/laws-check/step')->assertOk()->assertJson(['status' => 'idle', 'last' => ['total' => 2, 'same' => 1, 'changed' => 1, 'by' => 'Sample Admin']])
            ->assertJsonPath('changed.0.slug', 'sample-sales-act')->assertJsonPath('changed.0.page', 'https://lom.agc.gov.my/act-detail.php?act=9001');

        $this->getJson('/laws')->assertOk()->assertJsonPath('laws.1.check', 'changed')->assertJsonPath('laws.0.check', 'same');
        $this->assertSame(1, ActivityLog::where('action', 'Started a check of the law library against the publishers')->count());

        // A check can be stopped, and what it found stays.
        $this->postJson('/laws-check')->assertOk()->assertJson(['status' => 'running']);
        $this->postJson('/laws-check/stop')->assertOk()->assertJson(['status' => 'idle']);
        $this->assertSame('changed', Law::where('slug', 'sample-sales-act')->value('check_state'));
    }

    public function test_the_scheduler_runs_a_check_when_one_is_due_by_the_setting(): void
    {
        $this->law('sample-sales-act');
        LawLibrary::import();
        $this->sources(['sample-sales-act' => ['host' => 'lom.agc.gov.my', 'file' => 'https://lom.agc.gov.my/files/a.pdf', 'bytes' => 1000]]);
        Http::fake(['*' => Http::response('', 200, ['Content-Length' => '1000'])]);
        $admin = User::factory()->create(['role' => 'admin']);
        $ai = fn (string $every) => ['value' => json_encode(['lawcheck' => $every] + \App\Support\Firm::group('ai'))];

        $this->actingAs($admin)->putJson('/settings/ai', $ai('off'))->assertOk();
        $this->assertFalse(LawCheck::due());
        $this->artisan('laws:check --auto')->assertSuccessful();
        $this->assertNull(LawCheck::progress()['last']);

        $this->putJson('/settings/ai', $ai('week'))->assertOk();
        $this->putJson('/settings/ai', $ai('daily'))->assertStatus(422);
        $this->assertTrue(LawCheck::due());
        $this->artisan('laws:check --auto')->assertSuccessful();
        $this->artisan('laws:check --auto')->assertSuccessful();
        $this->assertSame(1, LawCheck::progress()['last']['same']);
        $this->assertFalse(LawCheck::due());

        $this->travel(8)->days();
        $this->assertTrue(LawCheck::due());
    }
}
