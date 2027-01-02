<?php

namespace Tests\Feature;

use App\Assistant\Assistant;
use App\Assistant\ClaudeAssistant;
use App\Assistant\Reply;
use App\Models\Chat;
use App\Models\ChatFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ChatFilesTest extends TestCase
{
    use RefreshDatabase;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function user(): User
    {
        return User::factory()->create();
    }

    private function assistant(Reply $reply): void
    {
        $this->app->instance(Assistant::class, new class($reply, $this->sent) implements Assistant
        {
            public function __construct(private Reply $reply, private array &$sent) {}

            public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?\App\Assistant\Tools $tools = null): Reply
            {
                $this->sent = $messages;

                return $this->reply;
            }
        });
    }

    private function pdf(string $extra = ''): string
    {
        return "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n3 0 obj << /Type /Page /Parent 2 0 R >> endobj\n".$extra."trailer << /Root 1 0 R >>\n%%EOF";
    }

    private function png(int $width = 40, int $height = 30): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * @param  array<string, string>  $parts
     */
    private function zip(array $parts): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($parts as $name => $data) {
            $zip->addFromString($name, $data);
        }
        $zip->close();
        $data = file_get_contents($path);
        unlink($path);

        return $data;
    }

    private function docx(): string
    {
        return $this->zip(['word/document.xml' => '<w:document><w:body>'
            .'<w:p><w:r><w:t>TENANCY AGREEMENT</w:t></w:r></w:p>'
            .'<w:p><w:r><w:t>Rent is RM2,500 &amp; due </w:t></w:r><w:r><w:t>monthly.</w:t></w:r><w:del><w:r><w:delText>Old words.</w:delText></w:r></w:del></w:p>'
            .'<w:tbl><w:tr><w:tc><w:p><w:r><w:t>Item</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>Sum</w:t></w:r></w:p></w:tc></w:tr></w:tbl>'
            .'</w:body></w:document>']);
    }

    private function xlsx(): string
    {
        return $this->zip([
            'xl/workbook.xml' => '<workbook><sheets><sheet name="Payments" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships><Relationship Id="rId1" Type="x" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/sharedStrings.xml' => '<sst><si><t>Date</t></si><si><t>Amount</t></si><si/><si><r><t>Paid </t></r><r><t>late</t></r></si></sst>',
            'xl/styles.xml' => '<styleSheet><cellXfs count="2"><xf numFmtId="0"/><xf numFmtId="14"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => '<worksheet><sheetData>'
                .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row>'
                .'<row r="2"><c r="A2" s="1"><v>46023</v></c><c r="B2"><v>2500.5</v></c><c r="D2" t="s"><v>3</v></c></row>'
                .'</sheetData></worksheet>',
        ]);
    }

    private function pptx(): string
    {
        return $this->zip([
            'ppt/slides/slide2.xml' => '<p:sld><a:p><a:r><a:t>Second slide</a:t></a:r></a:p></p:sld>',
            'ppt/slides/slide1.xml' => '<p:sld><a:p><a:r><a:t>Case summary</a:t></a:r></a:p><a:p><a:r><a:t>Three claims</a:t></a:r></a:p></p:sld>',
        ]);
    }

    private function upload(User $user, string $name, string $content)
    {
        return $this->actingAs($user)->post('/chats/files', ['file' => UploadedFile::fake()->createWithContent($name, $content)], ['Accept' => 'application/json']);
    }

    private function sentText(int $id): string
    {
        return Storage::disk('local')->get(ChatFile::findOrFail($id)->sent_path);
    }

    public function test_a_visitor_cannot_upload_or_open_files(): void
    {
        $this->post('/chats/files', [])->assertRedirect('/login');
        $this->get('/chats/files/1')->assertRedirect('/login');
    }

    public function test_a_pdf_is_kept_privately_and_sent_as_it_is(): void
    {
        $user = $this->user();

        $response = $this->upload($user, 'Agreement.pdf', $this->pdf())->assertCreated()
            ->assertJsonPath('name', 'Agreement.pdf')->assertJsonPath('kind', 'pdf');

        $file = ChatFile::findOrFail($response->json('id'));
        $this->assertSame($user->id, $file->user_id);
        $this->assertSame($file->path, $file->sent_path);
        $this->assertSame(1, $file->pages);
        $this->assertStringStartsWith('chat-files/'.$user->id.'/', $file->path);
        Storage::disk('local')->assertExists($file->path);
    }

    public function test_a_word_file_is_read_into_text(): void
    {
        $id = $this->upload($this->user(), 'Tenancy.docx', $this->docx())->assertCreated()->assertJsonPath('kind', 'text')->json('id');

        $text = $this->sentText($id);
        $this->assertStringContainsString("TENANCY AGREEMENT\nRent is RM2,500 & due monthly.", $text);
        $this->assertStringContainsString("Item\tSum", $text);
        $this->assertStringNotContainsString('Old words', $text);
    }

    public function test_a_word_file_gives_its_page_header_its_comments_and_its_footer(): void
    {
        $body = '<w:document><w:body><w:p><w:r><w:t>We act for the landlord.</w:t></w:r></w:p>'
            .'<w:p><mc:AlternateContent><mc:Choice><w:txbxContent><w:p><w:r><w:t>WITHOUT PREJUDICE</w:t></w:r></w:p></w:txbxContent></mc:Choice>'
            .'<mc:Fallback><w:txbxContent><w:p><w:r><w:t>WITHOUT PREJUDICE</w:t></w:r></w:p></w:txbxContent></mc:Fallback></mc:AlternateContent></w:p>'
            .'</w:body></w:document>';
        $header = '<w:hdr><w:p><w:r><w:t>Sample &amp; Partners, Advocates</w:t></w:r></w:p><w:p><w:r><w:t>Our ref: SP/123/2026</w:t></w:r></w:p></w:hdr>';

        $id = $this->upload($this->user(), 'Letter.docx', $this->zip([
            'word/document.xml' => $body,
            'word/header1.xml' => $header,
            // The same header kept again for the first page, and one that is only a page number.
            'word/header2.xml' => $header,
            'word/footer1.xml' => '<w:ftr><w:p><w:r><w:t>Page </w:t></w:r><w:r><w:t>1</w:t></w:r><w:r><w:t> of </w:t></w:r><w:r><w:t>3</w:t></w:r></w:p></w:ftr>',
            'word/footer2.xml' => '<w:ftr><w:p><w:r><w:t>Strictly private and confidential</w:t></w:r></w:p></w:ftr>',
            'word/comments.xml' => '<w:comments><w:comment><w:p><w:r><w:t>Check the rent figure.</w:t></w:r></w:p></w:comment></w:comments>',
        ]))->assertCreated()->json('id');

        $this->assertSame("Page header:\nSample & Partners, Advocates\nOur ref: SP/123/2026\n\nWe act for the landlord.\nWITHOUT PREJUDICE"
            ."\n\nComments in the margin:\nCheck the rent figure.\n\nPage footer:\nStrictly private and confidential", $this->sentText($id));
    }

    public function test_an_excel_file_is_read_into_rows_with_dates(): void
    {
        $id = $this->upload($this->user(), 'Payments.xlsx', $this->xlsx())->assertCreated()->json('id');

        $this->assertSame("Sheet: Payments\nDate\tAmount\n1 Jan 2026\t2500.5\t\tPaid late", $this->sentText($id));
    }

    public function test_a_powerpoint_file_is_read_slide_by_slide(): void
    {
        $id = $this->upload($this->user(), 'Summary.pptx', $this->pptx())->assertCreated()->json('id');

        $this->assertSame("Slide 1:\nCase summary\nThree claims\n\nSlide 2:\nSecond slide", $this->sentText($id));
    }

    public function test_text_files_are_sent_as_text_in_utf8(): void
    {
        $user = $this->user();

        $plain = ChatFile::findOrFail($this->upload($user, 'notes.txt', "Line one\nLine two")->assertCreated()->json('id'));
        $this->assertSame($plain->path, $plain->sent_path);

        $old = $this->upload($user, 'old.csv', "Name,Fee\nCaf\xE9,10")->assertCreated()->json('id');
        $this->assertSame("Name,Fee\nCafé,10", $this->sentText($old));
    }

    public function test_a_small_picture_is_sent_as_it_is_and_a_large_one_is_made_smaller(): void
    {
        config(['assistant.files.image_edge' => 100]);
        $user = $this->user();

        $small = ChatFile::findOrFail($this->upload($user, 'small.png', $this->png())->assertCreated()->assertJsonPath('kind', 'image')->json('id'));
        $this->assertSame($small->path, $small->sent_path);
        $this->assertSame('image/png', $small->sent_mime);

        $large = ChatFile::findOrFail($this->upload($user, 'large.png', $this->png(400, 200))->assertCreated()->json('id'));
        $this->assertNotSame($large->path, $large->sent_path);
        $this->assertSame('image/jpeg', $large->sent_mime);
        $this->assertSame([100, 50], array_slice(getimagesizefromstring(Storage::disk('local')->get($large->sent_path)), 0, 2));
        Storage::disk('local')->assertExists($large->path);
    }

    public function test_files_that_cannot_be_used_are_refused_with_the_reason(): void
    {
        $user = $this->user();
        $refused = fn (string $name, string $content) => $this->upload($user, $name, $content)->assertStatus(422)->json('errors.file.0');

        $this->assertStringContainsString('Attach PDF, Word', $refused('virus.exe', 'MZ'));
        $this->assertStringContainsString('Attach PDF, Word', $refused('old.xls', 'x'));
        $this->assertStringContainsString('is not a PDF file', $refused('fake.pdf', 'just words'));
        $this->assertStringContainsString('password-protected', $refused('locked.pdf', $this->pdf('5 0 obj << /Encrypt 6 0 R >> endobj ')));
        $this->assertStringContainsString('is not a PNG or JPG picture', $refused('fake.png', 'not a picture'));
        $this->assertStringContainsString('could not be opened', $refused('broken.docx', 'not a zip'));
        $this->assertStringContainsString('is not a Word document', $refused('wrong.docx', $this->pptx()));
        $this->assertStringContainsString('has no text', $refused('empty.txt', "  \n "));
        $this->assertStringContainsString('is not a text file', $refused('binary.txt', "ab\0cd"));

        config(['assistant.files.pdf_pages' => 0, 'assistant.files.other_mb' => 0, 'assistant.files.text_chars' => 5]);
        $this->assertStringContainsString('has 1 pages', $refused('long.pdf', $this->pdf()));
        $this->assertStringContainsString('other files up to 0 MB', $refused('big.txt', 'words'));

        config(['assistant.files.other_mb' => 10]);
        $this->assertStringContainsString('more text than one question can carry', $refused('long.txt', 'many words'));

        $this->assertDatabaseCount('chat_files', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_files_go_to_the_assistant_with_the_question_and_with_follow_ups(): void
    {
        $user = $this->user();
        $pdf = $this->upload($user, 'Agreement.pdf', $this->pdf())->json('id');
        $doc = $this->upload($user, 'Tenancy.docx', $this->docx())->json('id');
        $this->assistant(new Reply('Answer one.', 'end_turn', 'm', 100, 10));

        $body = $this->actingAs($user)->post('/chats/ask', ['text' => 'What is the rent?', 'file_ids' => [$doc, $pdf]])->streamedContent();

        $this->assertCount(1, $this->sent);
        $this->assertSame(['Tenancy.docx', 'Agreement.pdf'], array_map(fn ($f) => $f->name, $this->sent[0]['files']));
        $this->assertStringContainsString('"files":[{"id":'.$doc.',"name":"Tenancy.docx"', $body);
        $this->assertDatabaseHas('activity_logs', ['type' => 'Files', 'action' => 'Attached 2 files to a question']);

        $chat = Chat::firstOrFail();
        $this->actingAs($user)->post('/chats/ask', ['text' => 'And the deposit?', 'chat_id' => $chat->id])->streamedContent();

        $this->assertCount(3, $this->sent);
        $this->assertCount(2, $this->sent[0]['files']);
        $this->assertSame([], $this->sent[2]['files']);

        $shown = $this->actingAs($user)->getJson('/chats/'.$chat->id)->json();
        $this->assertSame(['Tenancy.docx', 'Agreement.pdf'], array_column($shown['turns'][0]['files'], 'name'));
        $this->assertFalse($shown['long']);
        $this->actingAs($user)->getJson('/chats')->assertJsonPath('0.files', 2);
    }

    public function test_an_archived_part_takes_its_files_out_of_what_is_sent(): void
    {
        config(['assistant.archive_after_tokens' => 1000]);
        $user = $this->user();
        $pdf = $this->upload($user, 'Agreement.pdf', $this->pdf())->json('id');

        $this->assistant(new Reply('Answer one.', 'end_turn', 'm', 5000, 10));
        $body = $this->actingAs($user)->post('/chats/ask', ['text' => 'First', 'file_ids' => [$pdf]])->streamedContent();
        $this->assertStringContainsString('"long":true', $body);
        $chat = Chat::firstOrFail();
        $this->assertTrue($this->actingAs($user)->getJson('/chats/'.$chat->id)->json('long'));

        $this->assistant(new Reply('Answer two.', 'end_turn', 'm', 50, 10));
        $this->actingAs($user)->post('/chats/ask', ['text' => 'Second', 'chat_id' => $chat->id])->streamedContent();
        $this->assertCount(1, $this->sent);
        $this->assertSame([], $this->sent[0]['files']);

        // Attached again from the chat's files, it is sent once more.
        $this->actingAs($user)->post('/chats/ask', ['text' => 'Third', 'chat_id' => $chat->id, 'file_ids' => [$pdf]])->streamedContent();
        $this->assertSame('Agreement.pdf', $this->sent[2]['files'][0]->name);

        $shown = $this->actingAs($user)->getJson('/chats/'.$chat->id)->json();
        $this->assertSame('Agreement.pdf', $shown['archive'][0]['turns'][0]['files'][0]['name']);
    }

    public function test_the_files_of_a_chat_are_capped_together(): void
    {
        config(['assistant.files.chat_mb' => 0]);
        $user = $this->user();
        $pdf = $this->upload($user, 'Agreement.pdf', $this->pdf())->json('id');

        $this->actingAs($user)->postJson('/chats/ask', ['text' => 'Hello', 'file_ids' => [$pdf]])
            ->assertStatus(422)->assertJsonPath('errors.text.0', 'The files in this chat would add up to more than 0 MB, which is the most that can be read together. Remove a file, or start a new chat for it.');

        $this->assertDatabaseCount('chats', 0);
    }

    public function test_a_question_takes_ten_files_at_most_and_only_your_own(): void
    {
        $user = $this->user();
        $theirs = $this->upload($this->user(), 'Private.pdf', $this->pdf())->json('id');

        $this->actingAs($user)->postJson('/chats/ask', ['text' => 'Hello', 'file_ids' => [$theirs]])
            ->assertStatus(422)->assertJsonPath('errors.text.0', 'One of the files is no longer on the server. Remove it, attach it again, then ask.');
        $this->actingAs($user)->postJson('/chats/ask', ['text' => 'Hello', 'file_ids' => range(1, 11)])
            ->assertStatus(422)->assertJsonPath('errors.file_ids.0', 'A question takes up to 10 files. Remove some, then ask again.');

        $this->actingAs($user)->get('/chats/files/'.$theirs)->assertNotFound();
        $this->actingAs($user)->deleteJson('/chats/files/'.$theirs)->assertNotFound();
        $this->assertDatabaseCount('chats', 0);
    }

    public function test_a_file_can_be_opened_and_an_unsent_one_taken_back(): void
    {
        $user = $this->user();
        $pdf = $this->upload($user, 'Agreement.pdf', $this->pdf())->json('id');
        $doc = $this->upload($user, 'Tenancy.docx', $this->docx())->json('id');

        $this->actingAs($user)->get('/chats/files/'.$pdf)->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline; filename=Agreement.pdf');
        $this->assertStringStartsWith('attachment;', $this->actingAs($user)->get('/chats/files/'.$doc)->headers->get('Content-Disposition'));

        $this->assistant(new Reply('Answer.', 'end_turn'));
        $this->actingAs($user)->post('/chats/ask', ['text' => 'Hello', 'file_ids' => [$pdf]])->streamedContent();

        $this->actingAs($user)->deleteJson('/chats/files/'.$pdf)->assertStatus(409);
        $this->actingAs($user)->deleteJson('/chats/files/'.$doc)->assertOk();

        $this->assertDatabaseHas('chat_files', ['id' => $pdf]);
        $this->assertDatabaseMissing('chat_files', ['id' => $doc]);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_uploads_never_sent_are_deleted_after_a_day(): void
    {
        $user = $this->user();
        $used = $this->upload($user, 'Used.pdf', $this->pdf())->json('id');
        $old = $this->upload($user, 'Old.docx', $this->docx())->json('id');
        $this->assistant(new Reply('Answer.', 'end_turn'));
        $this->actingAs($user)->post('/chats/ask', ['text' => 'Hello', 'file_ids' => [$used]])->streamedContent();

        $this->travel(25)->hours();
        $new = $this->upload($user, 'New.txt', 'words')->json('id');

        $this->artisan('files:prune')->expectsOutput('Deleted 1 unused upload.')->assertSuccessful();

        $this->assertDatabaseMissing('chat_files', ['id' => $old]);
        $this->assertDatabaseHas('chat_files', ['id' => $used]);
        $this->assertDatabaseHas('chat_files', ['id' => $new]);
        $this->assertCount(2, Storage::disk('local')->allFiles());
    }

    public function test_claude_gets_each_file_in_the_form_it_reads(): void
    {
        config(['assistant.files.image_edge' => 2576]);
        $user = $this->user();
        $files = [
            ChatFile::findOrFail($this->upload($user, 'Agreement.pdf', $this->pdf())->json('id')),
            ChatFile::findOrFail($this->upload($user, 'Photo.png', $this->png())->json('id')),
            ChatFile::findOrFail($this->upload($user, 'notes.txt', 'Meeting on Monday')->json('id')),
        ];

        $this->assertSame('Plain question', ClaudeAssistant::content(['role' => 'user', 'content' => 'Plain question']));

        $blocks = ClaudeAssistant::content(['role' => 'user', 'content' => 'What do these say?', 'files' => $files]);

        $this->assertSame(['document', 'text', 'image', 'text', 'text'], array_column($blocks, 'type'));
        $this->assertSame('Agreement.pdf', $blocks[0]['title']);
        $this->assertSame(['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode($this->pdf())], $blocks[0]['source']);
        $this->assertSame('Attached picture: Photo.png', $blocks[1]['text']);
        $this->assertSame('image/png', $blocks[2]['source']['mediaType']);
        $this->assertSame("Attached file: notes.txt\n\nMeeting on Monday\n\nEnd of attached file: notes.txt", $blocks[3]['text']);
        $this->assertSame('What do these say?', $blocks[4]['text']);

        Storage::disk('local')->delete($files[0]->path);
        $this->assertStringContainsString('no longer on the server', ClaudeAssistant::content(['role' => 'user', 'content' => 'Q', 'files' => [$files[0]]])[0]['text']);
    }
}
