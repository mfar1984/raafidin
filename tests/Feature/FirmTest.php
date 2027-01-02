<?php

namespace Tests\Feature;

use App\Assistant\Assistant;
use App\Assistant\ClaudeAssistant;
use App\Assistant\Cost;
use App\Assistant\Reply;
use App\Assistant\SystemPrompt;
use App\Models\ActivityLog;
use App\Models\Chat;
use App\Models\ChatFile;
use App\Models\LegalCase;
use App\Models\User;
use App\Support\Backup;
use App\Support\Firm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The firm's settings, its people and what each may do, spending, the log and backups.
 */
class FirmTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function admin(): User
    {
        return User::factory()->admin()->create(['password' => 'the-admin-test-password']);
    }

    private function staff(): User
    {
        return User::factory()->create();
    }

    /** Saves a tab with some fields changed from what is saved now. */
    private function save(User $by, string $group, array $changes)
    {
        app()->forgetInstance('firm.settings');

        return $this->actingAs($by)->putJson('/settings/'.$group, [
            'value' => json_encode(array_merge(Firm::group($group), $changes)), 'changed' => implode(', ', array_keys($changes)),
        ]);
    }

    private function assistant(Reply $reply): void
    {
        $this->app->instance(Assistant::class, new class($reply) implements Assistant
        {
            public function __construct(private Reply $reply) {}

            public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?\App\Assistant\Tools $tools = null): Reply
            {
                $onText($this->reply->text);

                return $this->reply;
            }
        });
    }

    public function test_only_the_people_trusted_with_settings_can_change_them(): void
    {
        $staff = $this->staff();
        $partner = User::factory()->partner()->create();
        $admin = $this->admin();

        $this->save($staff, 'general', ['firm' => 'Changed & Co'])->assertForbidden();
        $this->save($partner, 'general', ['firm' => 'Changed & Co'])->assertForbidden();
        $this->actingAs($staff)->getJson('/settings/log')->assertForbidden();
        $this->actingAs($staff)->getJson('/settings/state')->assertForbidden();
        $this->actingAs($staff)->postJson('/settings/backup')->assertForbidden();
        $this->actingAs($staff)->postJson('/people', [])->assertForbidden();
        $this->actingAs($staff)->get('/settings/backup/download')->assertForbidden();

        // Once the firm shares the settings with partners, a partner can change them, but still cannot manage people.
        $this->save($admin, 'security', ['admin' => 'partners'])->assertOk();
        $this->save($partner, 'general', ['firm' => 'Changed & Co'])->assertOk()->assertJsonPath('settings.general.firm', 'Changed & Co');
        $this->actingAs($partner)->postJson('/people', [])->assertForbidden();
        // A partner cannot take the settings away from partners: only an admin can.
        $this->save($partner, 'security', ['admin' => 'admin'])->assertStatus(422)->assertJsonValidationErrors('admin');
        $this->save($staff, 'general', ['firm' => 'Again'])->assertForbidden();
    }

    public function test_a_tab_is_saved_whole_and_a_wrong_value_saves_nothing(): void
    {
        $admin = $this->admin();

        $this->save($admin, 'general', ['firm' => '', 'email' => 'not-an-address'])
            ->assertStatus(422)->assertJsonPath('errors.firm.0', 'Enter the firm name.')->assertJsonPath('errors.email.0', 'Enter an email address like name@firm.com.');
        $this->save($admin, 'security', ['timeout' => '2'])->assertStatus(422)->assertJsonValidationErrors('timeout');
        $this->save($admin, 'ai', ['limit' => '500', 'rate' => ''])->assertStatus(422)
            ->assertJsonPath('errors.rate.0', 'Enter how many ringgit one US dollar costs, so the limit can be counted.');
        $this->actingAs($admin)->putJson('/settings/general', ['value' => 'not json'])->assertStatus(422);
        $this->actingAs($admin)->putJson('/settings/other', ['value' => '{}'])->assertNotFound();
        $this->assertDatabaseCount('firm_settings', 0);

        $this->save($admin, 'general', ['firm' => 'Sample & Partners', 'phone' => ' 03-1234 5678 ', 'datefmt' => 'dmy'])->assertOk()
            ->assertJsonPath('settings.general.phone', '03-1234 5678');
        $this->save($admin, 'security', ['timeout' => '60', 'maint' => true])->assertOk();

        app()->forgetInstance('firm.settings');
        $this->assertSame('Sample & Partners', Firm::name());
        $this->assertSame('60', Firm::get('security.timeout'));
        $this->assertTrue(Firm::get('security.maint'));
        // What was never changed keeps its usual value.
        $this->assertSame('all', Firm::get('security.caseaccess'));
        $this->assertDatabaseHas('activity_logs', ['type' => 'Settings', 'action' => 'Changed settings', 'detail' => 'Security: timeout, maint']);

        // The page gets the firm's name and settings with it.
        $this->actingAs($admin)->get('/')->assertOk()->assertSee('Sample &amp; Partners', false)->assertSee('"datefmt":"dmy"', false);
    }

    public function test_the_interface_is_in_bahasa_malaysia_when_the_firm_chooses_it(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/')->assertOk()->assertDontSee('lang-ms.js');
        $this->save($admin, 'general', ['lang' => 'ms'])->assertOk();
        $this->get('/')->assertOk()->assertSee('js/lang-ms.js');

        // The sign-in pages follow, since they are the firm's too.
        $this->post('/logout');
        $this->get('/login')->assertOk()->assertSee('js/lang-ms.js');
    }

    public function test_the_firms_rules_reach_claude(): void
    {
        $admin = $this->admin();
        $this->assertStringContainsString('followed by an English translation', SystemPrompt::text());
        $this->assertStringNotContainsString('Reply in Bahasa Malaysia', SystemPrompt::text());

        $this->save($admin, 'general', ['firm' => 'Sample & Partners', 'phone' => '03-1234 5678', 'city' => 'Shah Alam', 'datefmt' => 'dmy'])->assertOk();
        $this->save($admin, 'ai', ['anslang' => 'ms', 'courtlang' => 'ms', 'draft' => 'ask', 'kbfirst' => false, 'rules' => "Address clients as tuan or puan\n\nNever name the other side's lawyer."])->assertOk();

        app()->forgetInstance('firm.settings');
        $prompt = SystemPrompt::text();
        $this->assertStringContainsString('Sample & Partners', $prompt);
        $this->assertStringContainsString('telephone 03-1234 5678', $prompt);
        $this->assertStringContainsString('Write dates as 31/12/2026', $prompt);
        $this->assertStringContainsString('Reply in Bahasa Malaysia', $prompt);
        $this->assertStringContainsString('in Bahasa Malaysia only', $prompt);
        $this->assertStringContainsString('first ask the questions', $prompt);
        $this->assertStringNotContainsString('read them first', $prompt);
        $this->assertStringContainsString("- Address clients as tuan or puan.\n- Never name the other side's lawyer.", $prompt);
    }

    public function test_what_the_firms_letters_carry_reaches_claude(): void
    {
        $admin = $this->admin();
        $this->assertStringNotContainsString('Our ref', SystemPrompt::text());
        $this->assertStringNotContainsString('is signed by', SystemPrompt::text());

        $this->save($admin, 'general', [
            'tagline' => 'Advocates & Solicitors', 'bc' => 'BC/S/000/2020', 'hours' => 'Monday to Friday, 9:00 AM to 5:30 PM', 'refformat' => ' SP/LIT/{year}/{no} ',
            'signatory' => 'Sample Lawyer', 'signtitle' => 'Advocate & Solicitor', 'partners' => "Sample Lawyer, LL.B (Hons)\n\n  Second Sample Lawyer  ",
        ])->assertOk()->assertJsonPath('settings.general.refformat', 'SP/LIT/{year}/{no}');

        app()->forgetInstance('firm.settings');
        $prompt = SystemPrompt::text();
        $this->assertStringContainsString('line under the firm name Advocates & Solicitors', $prompt);
        $this->assertStringContainsString('office hours Monday to Friday, 9:00 AM to 5:30 PM', $prompt);
        $this->assertStringContainsString('Bar Council registration BC/S/000/2020', $prompt);
        $this->assertStringContainsString("The lawyers named on the firm's letterhead: Sample Lawyer, LL.B (Hons); Second Sample Lawyer.", $prompt);
        $this->assertStringContainsString('takes the form SP/LIT/{year}/{no}', $prompt);
        $this->assertStringContainsString('is signed by Sample Lawyer, Advocate & Solicitor, unless', $prompt);

        // A line that is too long is refused, and settings saved before these fields existed still load.
        $this->save($admin, 'general', ['refformat' => str_repeat('x', 81)])->assertStatus(422);
        app()->forgetInstance('firm.settings');
        \App\Models\FirmSetting::updateOrCreate(['key' => 'general'], ['value' => ['firm' => 'Older & Co', 'phone' => '03-1234 5678']]);
        app()->forgetInstance('firm.settings');
        $this->assertSame('', Firm::get('general.signatory'));
        $this->assertStringContainsString('telephone 03-1234 5678', SystemPrompt::text());
    }

    public function test_the_model_chosen_on_the_ai_tab_is_the_one_asked(): void
    {
        $admin = $this->admin();
        config(['assistant.model' => 'claude-opus-5-6']);
        app()->forgetInstance('firm.settings');

        $request = ClaudeAssistant::request('System', [['role' => 'user', 'content' => 'Q']], true);
        $this->assertSame('claude-opus-5-6', $request['model']);
        $this->assertSame('default', $request['fallbacks']);
        $this->assertSame(['thinking-display-titles-2026-12-01', 'server-side-fallback-2026-07-01'], $request['betas']);

        $this->save($admin, 'ai', ['model' => 'sonnet'])->assertOk()->assertJsonPath('state.model', 'claude-sonnet-5-6');

        // Haiku has no fallback model, so none is asked for.
        $this->save($admin, 'ai', ['model' => 'haiku'])->assertOk();
        $request = ClaudeAssistant::request('System', [['role' => 'user', 'content' => 'Q']], false);
        $this->assertSame('claude-haiku-5-5', $request['model']);
        $this->assertArrayNotHasKey('fallbacks', $request);
        $this->assertArrayNotHasKey('betas', $request);

        // Haiku costs more for each token once a question is longer than 100,000 tokens.
        $this->assertSame(0.0105, Cost::of(new Reply('A', 'end_turn', 'claude-haiku-5-5', 100000, 1000)));
        $this->assertSame(0.1025, Cost::of(new Reply('A', 'end_turn', 'claude-haiku-5-5', 200000, 1000)));
    }

    public function test_an_admin_adds_people_and_changes_them(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/people', ['name' => 'Sample Lawyer', 'email' => 'Lawyer@Firm.test', 'role' => 'partner', 'password' => 'short'])
            ->assertStatus(422)->assertJsonPath('errors.password.0', 'Use at least 12 characters for the password.');
        $id = $this->postJson('/people', ['name' => 'Sample Lawyer', 'email' => 'Lawyer@Firm.test', 'role' => 'partner', 'password' => 'a-long-test-password'])
            ->assertCreated()->assertJsonPath('email', 'lawyer@firm.test')->assertJsonPath('role', 'partner')->assertJsonPath('active', true)->json('id');
        $this->postJson('/people', ['name' => 'Twin', 'email' => 'lawyer@firm.test', 'role' => 'staff', 'password' => 'a-long-test-password'])
            ->assertStatus(422)->assertJsonPath('errors.email.0', 'Someone already signs in with that email address.');
        $this->postJson('/people', ['name' => 'Owner', 'email' => 'owner@firm.test', 'role' => 'owner', 'password' => 'a-long-test-password'])->assertStatus(422);

        $this->putJson('/people/'.$id, ['role' => 'staff', 'name' => 'Sample Clerk'])->assertOk()->assertJsonPath('role', 'staff')->assertJsonPath('name', 'Sample Clerk');
        $this->assertDatabaseHas('activity_logs', ['action' => 'Changed a person', 'detail' => 'Sample Clerk: name, role to Staff']);

        // Admins see everyone with the details; other people see only names, for adding them to a case.
        $this->getJson('/people')->assertJsonCount(2)->assertJsonFragment(['email' => 'lawyer@firm.test']);
        $this->actingAs(User::findOrFail($id))->getJson('/people')->assertJsonCount(2)->assertJsonMissingPath('0.email');
    }

    public function test_the_firm_always_keeps_one_admin_who_can_sign_in(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->putJson('/people/'.$admin->id, ['role' => 'staff'])
            ->assertStatus(422)->assertJsonPath('errors.role.0', 'This is the only admin. Make someone else an admin first.');
        $this->putJson('/people/'.$admin->id, ['active' => false])->assertStatus(422);

        $second = User::factory()->admin()->create();
        $this->putJson('/people/'.$admin->id, ['active' => false])->assertStatus(422)->assertJsonPath('errors.active.0', 'You cannot turn off your own account.');
        $this->putJson('/people/'.$admin->id, ['role' => 'partner'])->assertOk();
        $this->assertTrue($second->fresh()->isAdmin());
        // No longer an admin, so no longer able to manage people.
        $this->actingAs($admin->fresh())->putJson('/people/'.$second->id, ['role' => 'staff'])->assertForbidden();
    }

    public function test_an_account_that_is_turned_off_cannot_sign_in_or_go_on_working(): void
    {
        $admin = $this->admin();
        $person = User::factory()->create(['email' => 'leaver@firm.test', 'password' => 'a-long-test-password']);

        $this->actingAs($person)->getJson('/chats')->assertOk();
        $this->actingAs($admin)->putJson('/people/'.$person->id, ['active' => false])->assertOk()->assertJsonPath('active', false);

        // Already signed in somewhere: the next request is refused.
        $this->actingAs($person->fresh())->getJson('/chats')->assertUnauthorized();
        $this->assertGuest();

        $this->post('/login', ['email' => 'leaver@firm.test', 'password' => 'a-long-test-password'])
            ->assertSessionHasErrors(['login' => 'This account has been turned off. Ask an admin of the firm.']);
        $this->assertGuest();

        $this->actingAs($admin)->putJson('/people/'.$person->id, ['active' => true])->assertOk();
        $this->post('/logout');
        $this->post('/login', ['email' => 'leaver@firm.test', 'password' => 'a-long-test-password'])->assertRedirect('/');
    }

    public function test_a_person_changes_their_own_password(): void
    {
        $user = User::factory()->create(['password' => 'the-old-test-password']);

        $this->actingAs($user)->postJson('/account/password', ['current' => 'wrong', 'password' => 'a-new-test-password', 'password_confirmation' => 'a-new-test-password'])
            ->assertStatus(422)->assertJsonPath('errors.current.0', 'That password is not right.');
        $this->postJson('/account/password', ['current' => 'the-old-test-password', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertStatus(422)->assertJsonPath('errors.password.0', 'Use at least 12 characters.');
        $this->postJson('/account/password', ['current' => 'the-old-test-password', 'password' => 'a-new-test-password', 'password_confirmation' => 'another-test-password'])
            ->assertStatus(422)->assertJsonPath('errors.password.0', 'The two new passwords do not match.');

        $this->postJson('/account/password', ['current' => 'the-old-test-password', 'password' => 'a-new-test-password', 'password_confirmation' => 'a-new-test-password'])->assertOk();
        $this->assertTrue(password_verify('a-new-test-password', $user->fresh()->password));
        $this->assertDatabaseHas('activity_logs', ['type' => 'Sign-in', 'action' => 'Password changed']);
    }

    public function test_case_folders_can_be_limited_to_the_people_on_the_case(): void
    {
        $admin = $this->admin();
        $owner = $this->staff();
        $other = $this->staff();
        $partner = User::factory()->partner()->create();

        $id = $this->actingAs($owner)->postJson('/cases', ['name' => 'Sample v Example', 'client' => 'Sample Client Sdn Bhd'])->assertCreated()->json('id');
        $fileId = $this->post('/cases/'.$id.'/files', ['file' => UploadedFile::fake()->createWithContent('Agreement.txt', 'The agreement.')], ['Accept' => 'application/json'])->assertCreated()->json('id');

        // As the firm starts out, everyone opens every case.
        $this->actingAs($other)->getJson('/cases')->assertJsonCount(1, 'cases');

        $this->save($admin, 'security', ['caseaccess' => 'members'])->assertOk();

        $this->actingAs($other)->getJson('/cases')->assertJsonCount(0, 'cases');
        $this->putJson('/cases/'.$id, ['name' => 'Renamed'])->assertNotFound();
        $this->deleteJson('/cases/'.$id)->assertNotFound();
        $this->get('/chats/files/'.$fileId)->assertNotFound();
        $this->putJson('/cases/'.$id.'/people', ['user_ids' => [$other->id]])->assertNotFound();
        $this->postJson('/chats/ask', ['text' => 'What does it say?', 'case_ids' => [$id]])->assertStatus(422);

        // Admins, partners and the person who registered the case always can.
        foreach ([$admin, $partner, $owner] as $who) {
            $this->actingAs($who)->getJson('/cases')->assertJsonCount(1, 'cases')->assertJsonPath('cases.0.owner', $owner->id);
        }

        // The owner adds the other person, who can then open the case but not change who is on it.
        $this->actingAs($owner)->putJson('/cases/'.$id.'/people', ['user_ids' => [$other->id]])->assertOk()->assertJsonPath('people', [$other->id]);
        $this->actingAs($other)->getJson('/cases')->assertJsonCount(1, 'cases')->assertJsonPath('cases.0.people', [$other->id]);
        $this->get('/chats/files/'.$fileId)->assertOk();
        $this->putJson('/cases/'.$id.'/people', ['user_ids' => []])->assertForbidden();

        $this->actingAs($partner)->putJson('/cases/'.$id.'/people', ['user_ids' => []])->assertOk();
        $this->actingAs($other)->getJson('/cases')->assertJsonCount(0, 'cases');
    }

    public function test_a_chat_is_deleted_with_its_own_files_but_not_the_case_folder_or_the_spending(): void
    {
        $user = $this->staff();
        $caseId = $this->actingAs($user)->postJson('/cases', ['name' => 'Sample v Example', 'client' => 'Sample Client Sdn Bhd'])->json('id');
        $inFolder = $this->post('/cases/'.$caseId.'/files', ['file' => UploadedFile::fake()->createWithContent('Agreement.txt', 'The agreement.')], ['Accept' => 'application/json'])->json('id');
        $own = $this->post('/chats/files', ['file' => UploadedFile::fake()->createWithContent('Note.txt', 'A note.')], ['Accept' => 'application/json'])->assertCreated()->json('id');

        $this->assistant(new Reply('The answer.', 'end_turn', 'claude-opus-5-6', 1000, 100));
        $this->post('/chats/ask', ['text' => 'What do these say?', 'file_ids' => [$own], 'case_ids' => [$caseId]])->streamedContent();
        $chat = Chat::firstOrFail();
        $ownPath = ChatFile::findOrFail($own)->path;
        Storage::disk('local')->assertExists($ownPath);

        $this->actingAs($this->staff())->deleteJson('/chats/'.$chat->id)->assertNotFound();
        $this->actingAs($user)->deleteJson('/chats/'.$chat->id)->assertOk();

        $this->assertDatabaseCount('chats', 0);
        $this->assertDatabaseCount('chat_messages', 0);
        $this->assertDatabaseMissing('chat_files', ['id' => $own]);
        Storage::disk('local')->assertMissing($ownPath);
        $this->assertDatabaseHas('chat_files', ['id' => $inFolder, 'legal_case_id' => $caseId]);
        $this->assertDatabaseHas('activity_logs', ['type' => 'Chat', 'action' => 'Deleted a chat']);
        // What the answer cost is still counted.
        $this->assertSame(1, DB::table('ai_usage')->count());
        $this->assertSame(0.006, (float) DB::table('ai_usage')->value('cost_usd'));
    }

    public function test_questions_stop_during_maintenance_and_at_the_monthly_limit(): void
    {
        $admin = $this->admin();
        $staff = $this->staff();
        $this->assistant(new Reply('The answer.', 'end_turn', 'claude-opus-5-6', 1000000, 100000));

        $this->save($admin, 'security', ['maint' => true, 'maintmsg' => 'Back at two o’clock.'])->assertOk();
        $this->actingAs($staff)->postJson('/chats/ask', ['text' => 'Q'])->assertStatus(422)->assertJsonPath('errors.text.0', 'Back at two o’clock.');
        // The people who look after the settings can still ask, to check the assistant works. This answer costs US$6.
        $this->actingAs($admin)->post('/chats/ask', ['text' => 'Q'])->assertOk()->streamedContent();
        $this->save($admin, 'security', ['maint' => false])->assertOk();

        // A limit with no rate cannot be counted, so it cannot be saved. RM 200 at 4.50 is about US$44.
        $this->save($admin, 'ai', ['limit' => '200', 'rate' => '4.5'])->assertOk()
            ->assertJsonPath('state.spend.usd', 6)->assertJsonPath('state.spend.myr', 27)->assertJsonPath('state.spend.limit', 200)->assertJsonPath('state.spend.answers', 1);
        $this->actingAs($staff)->post('/chats/ask', ['text' => 'Q'])->assertOk()->streamedContent();

        DB::table('ai_usage')->insert(['user_id' => $staff->id, 'model' => 'claude-opus-5-6', 'input_tokens' => 1, 'output_tokens' => 1, 'cost_usd' => 40, 'created_at' => now()]);
        $this->actingAs($staff)->postJson('/chats/ask', ['text' => 'Q'])->assertStatus(422);
        $this->assertStringContainsString('spending limit of RM 200', $this->actingAs($admin)->postJson('/chats/ask', ['text' => 'Q'])->json('errors.text.0'));

        // Last month's spending does not count against this month.
        DB::table('ai_usage')->update(['created_at' => now()->startOfMonth()->subDay()]);
        $this->actingAs($staff)->post('/chats/ask', ['text' => 'Q'])->assertOk()->streamedContent();
    }

    public function test_the_log_is_searched_and_downloaded(): void
    {
        $admin = $this->admin();
        ActivityLog::record('Case', 'Registered a case', 'Sample v Example', $admin);
        ActivityLog::record('Sign-in', 'Signed in', 'This device', $admin);
        ActivityLog::record('Case', 'Deleted a case', '=HYPERLINK("http://example.test")', $admin);

        $this->actingAs($admin)->getJson('/settings/log')->assertOk()->assertJsonCount(3, 'rows')->assertJsonPath('more', false)->assertJsonPath('rows.0.action', 'Deleted a case');
        $this->getJson('/settings/log?type=Case')->assertJsonCount(2, 'rows');
        $this->getJson('/settings/log?q=sample')->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.detail', 'Sample v Example');
        // A percent sign is searched for as itself, not as "anything".
        $this->getJson('/settings/log?q=%25')->assertJsonCount(0, 'rows');

        // What only the browser sees is reported by it, within the kinds it may report.
        $this->postJson('/activity', ['type' => 'Chat', 'action' => 'Downloaded a draft', 'detail' => 'Letter of demand'])->assertOk();
        $this->postJson('/activity', ['type' => 'Sign-in', 'action' => 'Signed in', 'detail' => ''])->assertStatus(422);
        // A line the server writes itself cannot be made up from a browser.
        $this->postJson('/activity', ['type' => 'Case', 'action' => 'Deleted a case', 'detail' => 'Sample v Example'])->assertStatus(422);

        $csv = $this->get('/settings/log/download?type=Case')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="Activity log.csv"')->streamedContent();
        $this->assertStringContainsString('When,Who,Kind,Action,Detail', $csv);
        $this->assertStringContainsString('Sample v Example', $csv);
        $this->assertStringNotContainsString('Signed in', $csv);
        // A cell that would run as a formula is written as text.
        $this->assertStringContainsString('"\'=HYPERLINK', $csv);
    }

    public function test_a_backup_is_made_downloaded_and_put_back(): void
    {
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('This PHP has no zip extension.');
        }

        $admin = $this->admin();
        $caseId = $this->actingAs($admin)->postJson('/cases', ['name' => 'Sample v Example', 'client' => 'Sample Client Sdn Bhd'])->json('id');
        $fileId = $this->post('/cases/'.$caseId.'/files', ['file' => UploadedFile::fake()->createWithContent('Agreement.txt', 'The agreement.')], ['Accept' => 'application/json'])->json('id');
        $path = ChatFile::findOrFail($fileId)->path;

        $this->get('/settings/backup/download')->assertNotFound();
        $made = $this->postJson('/settings/backup')->assertOk()->assertJsonPath('backup.by', $admin->name)->assertJsonPath('storage.files', 1)->json('backup');
        $this->assertGreaterThan(0, $made['size']);
        $this->assertDatabaseHas('activity_logs', ['type' => 'Maintenance', 'action' => 'Backup completed']);
        $this->get('/settings/backup/download')->assertOk()->assertDownload($made['file']);

        // Everything is lost, then the backup is put back.
        LegalCase::query()->delete();
        ChatFile::query()->delete();
        Storage::disk('local')->delete($path);

        $this->artisan('backup:restore', ['file' => $made['file'], '--force' => true])->assertSuccessful();
        $this->assertDatabaseHas('legal_cases', ['id' => $caseId, 'name' => 'Sample v Example']);
        $this->assertSame('The agreement.', Storage::disk('local')->get($path));
        $this->assertTrue(User::findOrFail($admin->id)->isAdmin());

        // A backup never holds an earlier backup, and only the newest few are kept.
        $this->artisan('backup:run')->assertSuccessful();
        $zip = new \ZipArchive;
        $zip->open(Backup::folder().DIRECTORY_SEPARATOR.Backup::all()[0]);
        $names = array_map(fn (int $i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $zip->close();
        $this->assertContains('database/users.jsonl', $names);
        $this->assertContains('files/'.str_replace('\\', '/', $path), $names);
        $this->assertEmpty(array_filter($names, fn (string $n) => str_starts_with($n, 'files/backups/') || str_contains($n, 'sessions')));
    }

    public function test_old_chats_are_deleted_only_when_the_firm_sets_a_time(): void
    {
        $admin = $this->admin();
        $old = Chat::create(['user_id' => $admin->id, 'title' => 'Old chat']);
        $old->forceFill(['asked_at' => now()->subYears(2), 'created_at' => now()->subYears(2)])->save();
        $recent = Chat::create(['user_id' => $admin->id, 'title' => 'Recent chat']);
        $recent->forceFill(['asked_at' => now()->subMonths(2), 'created_at' => now()->subYears(2)])->save();

        $this->artisan('chats:prune')->expectsOutput('Chats are kept until someone deletes them.')->assertSuccessful();
        $this->assertDatabaseCount('chats', 2);

        $this->save($admin, 'security', ['keep' => '1'])->assertOk();
        $this->artisan('chats:prune')->expectsOutput('Deleted 1 chat.')->assertSuccessful();
        $this->assertDatabaseMissing('chats', ['id' => $old->id]);
        $this->assertDatabaseHas('chats', ['id' => $recent->id]);
        $this->assertDatabaseHas('activity_logs', ['who' => 'System', 'action' => 'Deleted old chats']);
    }
}
