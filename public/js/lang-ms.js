/* Bahasa Malaysia for the interface.
   The app writes its screens in English. This file turns that text into Malay as it appears on the page:
   - PAIRS: a whole English string and its Malay string, matched against the whole trimmed text of a text node
     and against the placeholder, title and aria-label attributes.
   - PATTERNS: the same, for strings with a number, a date or a name in them. Every pattern is anchored (^...$).
   Nothing is replaced inside a longer text, so what people type (case names, chat titles, file names) stays as it is.
   To add a string: put the English and the Malay in PAIRS, or add a pattern with add(). */
(function (global) {
  'use strict';

  /* The chat thread holds questions and Claude's answers, so nothing inside #thread is touched.
     Set to true to also translate the app's own labels in the thread (You, Copy, Download, the token line,
     archived parts, status lines). Answers and questions stay untouched either way. */
  var THREAD_UI = true;

  /* ---------- Whole strings: English, Malay ---------- */
  var PAIRS = [
    /* Rail and side panel */
    'Main', 'Utama',
    'Home', 'Laman utama',
    'Search', 'Carian',
    'Case', 'Kes',
    'Cases', 'Kes',
    'My knowledge base', 'Pangkalan pengetahuan saya',
    'Settings', 'Tetapan',
    'Sign out', 'Log keluar',
    'Sign in', 'Log masuk',
    'Show or hide the list of chats', 'Tunjukkan atau sembunyikan senarai chat',
    'Chats', 'Chat',
    'New chat', 'Chat baharu',
    'Today', 'Hari ini',
    'Yesterday', 'Semalam',
    'Previous 7 days', '7 hari lepas',
    'Earlier', 'Lebih awal',
    'No chats yet. Ask a question to start one.', 'Belum ada chat. Tanya soalan untuk memulakannya.',
    'Your chats could not be loaded. Check the connection, then reload the page.', 'Chat anda tidak dapat dimuatkan. Semak sambungan, kemudian muat semula halaman.',

    /* Home */
    'Ask a question about Malaysian law', 'Tanya soalan tentang undang-undang Malaysia',
    'Answers come from Claude’s knowledge of Malaysian Acts and court decisions, and from the files you attach. The source is named beside every point, so you can check it.',
      'Jawapan datang daripada pengetahuan Claude tentang Akta dan keputusan mahkamah Malaysia, serta daripada fail yang anda lampirkan. Sumber dinyatakan di sebelah setiap perkara, supaya anda boleh menyemaknya.',
    'Your question', 'Soalan anda',
    'Type your question', 'Taip soalan anda',
    'Drop files here to attach them', 'Lepaskan fail di sini untuk melampirkannya',
    'Attach files', 'Lampirkan fail',
    'Malaysian law only', 'Undang-undang Malaysia sahaja',
    'Send question', 'Hantar soalan',
    'This assistant answers from:', 'Pembantu ini menjawab berdasarkan:',
    'Federal Acts and subsidiary legislation', 'Akta Persekutuan dan perundangan subsidiari',
    'State enactments and ordinances, including Sabah and Sarawak', 'Enakmen dan ordinan negeri, termasuk Sabah dan Sarawak',
    'Decisions of Malaysian courts and the Industrial Court', 'Keputusan mahkamah Malaysia dan Mahkamah Perusahaan',
    'Files you attach to the chat', 'Fail yang anda lampirkan pada chat',
    'It declines questions on the law of other countries.', 'Soalan tentang undang-undang negara lain tidak dijawab.',
    'General information on Malaysian law, not legal advice. Check each source before you rely on it.',
      'Maklumat am tentang undang-undang Malaysia, bukan nasihat guaman. Semak setiap sumber sebelum anda bergantung padanya.',
    'Or start with an example', 'Atau mulakan dengan contoh',
    'Can we dismiss an employee for poor performance?', 'Bolehkah kami memberhentikan pekerja kerana prestasi yang lemah?',
    'Employment', 'Pekerjaan',
    'Draft a defence to the claim for unpaid invoices', 'Drafkan pembelaan terhadap tuntutan invois yang belum dibayar',
    'Draft you can download', 'Draf yang boleh dimuat turun',
    'How long do I have to sue for breach of contract?', 'Berapa lamakah tempoh untuk saya menyaman kerana kemungkiran kontrak?',
    'Contract', 'Kontrak',
    'What is the notice period in Singapore?', 'Berapakah tempoh notis di Singapura?',
    'Outside Malaysian law', 'Di luar undang-undang Malaysia',

    /* Attaching files */
    'Upload files', 'Muat naik fail',
    'Import case folder', 'Import folder kes',
    'Attach PDF, Word (.docx), Excel (.xlsx), PowerPoint (.pptx), CSV, TXT, MD, PNG or JPG files.',
      'Lampirkan fail PDF, Word (.docx), Excel (.xlsx), PowerPoint (.pptx), CSV, TXT, MD, PNG atau JPG.',
    'A case folder takes PDF, Word (.docx), Excel (.xlsx), PowerPoint (.pptx), CSV, TXT, MD, PNG and JPG files. Save other files in one of these forms first.',
      'Folder kes menerima fail PDF, Word (.docx), Excel (.xlsx), PowerPoint (.pptx), CSV, TXT, MD, PNG dan JPG. Simpan fail lain dalam salah satu format ini dahulu.',
    'The question could not be sent. Shorten it, then ask again.', 'Soalan tidak dapat dihantar. Pendekkan soalan, kemudian tanya semula.',

    /* Chat */
    'Chat title, click to edit', 'Tajuk chat, klik untuk mengedit',
    'Files', 'Fail',
    'Delete chat', 'Padam chat',
    'Suggested next questions', 'Cadangan soalan seterusnya',
    'You', 'Anda',
    'Opening the chat…', 'Membuka chat…',
    'This chat could not be opened. Check the connection, then open it again.', 'Chat ini tidak dapat dibuka. Semak sambungan, kemudian buka semula.',
    'This chat has grown long. Your next question starts a new part: the earlier questions and their files are archived, kept for reading but no longer sent to Claude. To keep using a file, attach it again from Files.',
      'Chat ini sudah panjang. Soalan anda yang seterusnya memulakan bahagian baharu: soalan terdahulu dan failnya diarkibkan, disimpan untuk dibaca tetapi tidak lagi dihantar kepada Claude. Untuk terus menggunakan sesuatu fail, lampirkan semula dari Fail.',
    'The new name could not be saved, so the chat keeps its old name. Check the connection, then try again.',
      'Nama baharu tidak dapat disimpan, jadi chat mengekalkan nama lamanya. Semak sambungan, kemudian cuba lagi.',
    'Sources for this paragraph', 'Sumber untuk perenggan ini',
    'Also relied on:', 'Turut dirujuk:',
    'The answer reached the length limit and stops here. Ask for the rest in a new question.', 'Jawapan telah mencapai had panjang dan berhenti di sini. Minta bakinya dalam soalan baharu.',
    'What the assistant has worked on so far', 'Perkara yang telah diusahakan oleh pembantu setakat ini',
    'Reading the question', 'Membaca soalan',
    'Reading the files and working out the answer. With this many files it can take several minutes.',
      'Membaca fail dan menyediakan jawapan. Dengan fail sebanyak ini, ia boleh mengambil masa beberapa minit.',
    'Working out the answer. A hard question can take a minute or more.', 'Menyediakan jawapan. Soalan yang sukar boleh mengambil masa seminit atau lebih.',
    'Writing the answer', 'Menulis jawapan',
    'Working out the answer', 'Menyediakan jawapan',
    'Stopping this answer', 'Menghentikan jawapan ini',
    'The server cannot be reached right now. The answer is still being written there; this page keeps trying.',
      'Pelayan tidak dapat dihubungi sekarang. Jawapan masih ditulis di sana; halaman ini terus mencuba.',
    'You stopped this answer here, before it was finished.', 'Anda menghentikan jawapan ini di sini, sebelum ia selesai.',
    'You stopped this answer before anything was written.', 'Anda menghentikan jawapan ini sebelum apa-apa ditulis.',
    'The answer could not be stopped. Your question is sent when it has finished.', 'Jawapan tidak dapat dihentikan. Soalan anda dihantar apabila ia selesai.',
    'This chat is still writing its earlier answer. Ask again when that answer has finished, or stop it first.',
      'Chat ini masih menulis jawapan terdahulu. Tanya semula apabila jawapan itu selesai, atau hentikannya dahulu.',
    'The server stopped before this answer was finished. Ask it again.', 'Pelayan berhenti sebelum jawapan ini selesai. Tanya semula.',
    'The server ran into a problem while writing this answer, so it is not finished. Ask it again. The details are in the server log.',
      'Pelayan menghadapi masalah semasa menulis jawapan ini, jadi ia tidak selesai. Tanya semula. Butirannya ada dalam log pelayan.',
    /* Questions waiting in line */
    'Type your next question. Enter keeps it waiting, Ctrl+Enter sends it now.', 'Taip soalan seterusnya. Enter untuk menunggu giliran, Ctrl+Enter untuk hantar sekarang.',
    'Keep this question waiting', 'Letak soalan ini dalam giliran',
    'Questions waiting to be sent', 'Soalan yang menunggu untuk dihantar',
    'Not sent', 'Tidak dihantar',
    'Send now', 'Hantar sekarang',
    'Send now and stop the answer being written', 'Hantar sekarang dan hentikan jawapan yang sedang ditulis',
    'Put back in the question box', 'Kembalikan ke kotak soalan',
    'Remove this question', 'Buang soalan ini',
    'Send or clear what is in the question box first.', 'Hantar atau kosongkan dahulu apa yang ada dalam kotak soalan.',
    'The server could not be reached. Check the connection, then ask again.', 'Pelayan tidak dapat dihubungi. Semak sambungan, kemudian tanya semula.',
    'This question was not answered. Ask it again.', 'Soalan ini tidak dijawab. Tanya semula.',
    'Copy', 'Salin',
    'Copied', 'Disalin',
    'Press Ctrl+C', 'Tekan Ctrl+C',
    'Download', 'Muat turun',
    'Downloaded', 'Dimuat turun',
    'Downloading', 'Memuat turun',
    'Show or hide the draft', 'Tunjukkan atau sembunyikan draf',
    'Draft', 'Draf',
    'Open', 'Buka',
    'Close', 'Tutup',
    'Files in this chat', 'Fail dalam chat ini',
    'Everything pasted or uploaded in this chat, archived parts included. Attach a file again to ask about it.',
      'Semua yang ditampal atau dimuat naik dalam chat ini, termasuk bahagian yang diarkibkan. Lampirkan semula fail untuk bertanya tentangnya.',
    'Part of the chat', 'Bahagian chat',
    'Current part', 'Bahagian semasa',
    'Attach again', 'Lampirkan semula',

    /* Search */
    'Chat history', 'Sejarah chat',
    'Open a past chat to carry on where you stopped.', 'Buka chat lama untuk menyambung dari tempat anda berhenti.',
    'Search your past chats', 'Cari chat lama anda',
    'Delete this chat', 'Padam chat ini',
    'No chats yet. Ask a question on Home to start one.', 'Belum ada chat. Tanya soalan di Laman utama untuk memulakannya.',

    /* My knowledge base */
    'Breadcrumb', 'Laluan navigasi',
    'Client', 'Klien',
    'Not set', 'Belum ditetapkan',
    'Client not set', 'Klien belum ditetapkan',
    'Case number', 'Nombor kes',
    'Court or authority', 'Mahkamah atau pihak berkuasa',
    'Start a chat with this case', 'Mulakan chat dengan kes ini',
    'Open the case workflow', 'Buka aliran kerja kes',
    'File', 'Fail',
    'Added', 'Ditambah',
    'Size', 'Saiz',
    'Ready for chat', 'Sedia untuk chat',
    'Action', 'Tindakan',
    'Ready', 'Sedia',
    'Uploading', 'Memuat naik',
    'No files yet. Upload the documents for this case, several at a time if you like.', 'Belum ada fail. Muat naik dokumen untuk kes ini, beberapa sekali gus jika anda mahu.',
    'Chat folders', 'Folder chat',
    'The images and files from this chat. They stay here even after the earlier part of the chat is archived.',
      'Imej dan fail daripada chat ini. Semuanya kekal di sini walaupun selepas bahagian awal chat diarkibkan.',
    'Open this chat', 'Buka chat ini',
    'This chat has no files.', 'Chat ini tiada fail.',
    'Every case registered under Case has a folder here for its documents. In a chat, import the folder and the assistant reads it directly, with no second upload.',
      'Setiap kes yang didaftarkan di bawah Kes mempunyai folder di sini untuk dokumennya. Dalam chat, import folder itu dan pembantu membacanya terus, tanpa perlu memuat naik semula.',
    'Last updated', 'Kemas kini terakhir',
    'No case folders yet. Register a case under Case, then add its documents here.', 'Belum ada folder kes. Daftar kes di bawah Kes, kemudian tambah dokumennya di sini.',
    'Every image and file pasted or uploaded in a chat is kept in that chat’s folder. Open the chat to use them again.',
      'Setiap imej dan fail yang ditampal atau dimuat naik dalam chat disimpan dalam folder chat itu. Buka chat untuk menggunakannya semula.',
    'Nothing yet. Paste an image or drop a file into a chat, and its folder appears here.', 'Belum ada apa-apa. Tampal imej atau lepaskan fail ke dalam chat, dan foldernya akan muncul di sini.',
    'Opening the folder…', 'Membuka folder…',
    'The folder could not be opened. Check the connection, then try again.', 'Folder tidak dapat dibuka. Semak sambungan, kemudian cuba lagi.',
    'The cases could not be loaded. Check the connection, then reload the page.', 'Kes tidak dapat dimuatkan. Semak sambungan, kemudian muat semula halaman.',
    'Loading the cases…', 'Memuatkan kes…',
    'Save files to a case folder', 'Simpan fail ke folder kes',
    'These files are kept together, so you can import them into a chat as one folder.', 'Fail ini disimpan bersama, supaya anda boleh mengimportnya ke dalam chat sebagai satu folder.',
    'Case folder name', 'Nama folder kes',
    'For example, Unpaid invoices claim', 'Contohnya, Tuntutan invois belum dibayar',
    'Or add to an existing case:', 'Atau tambah pada kes sedia ada:',
    'Cancel', 'Batal',
    'Save to folder', 'Simpan ke folder',
    'The case folder could not be made. Check the connection, then try again.', 'Folder kes tidak dapat dibuat. Semak sambungan, kemudian cuba lagi.',
    'This cannot be undone.', 'Tindakan ini tidak boleh dibuat asal.',
    'Its questions and answers are deleted for good, with the files that were uploaded only to this chat. Files in a case folder stay. This cannot be undone.',
      'Soalan dan jawapannya dipadam selama-lamanya, bersama fail yang dimuat naik hanya ke chat ini. Fail dalam folder kes kekal. Tindakan ini tidak boleh dibuat asal.',

    /* Import case folders */
    'Import case folders', 'Import folder kes',
    'Tick a folder to bring every file in it, or choose its files one by one. Nothing is uploaded again.', 'Tandakan folder untuk membawa semua fail di dalamnya, atau pilih failnya satu demi satu. Tiada apa-apa yang dimuat naik semula.',
    'Choose files', 'Pilih fail',
    'Hide files', 'Sembunyi fail',
    'Already in this chat', 'Sudah ada dalam chat ini',
    'Clear', 'Kosongkan',
    'Select', 'Pilih',
    'No folder selected', 'Tiada folder dipilih',
    'No files yet', 'Belum ada fail',
    'No cases yet. Register a case under Case first, then add its documents in My knowledge base.',
      'Belum ada kes. Daftar kes di bawah Kes dahulu, kemudian tambah dokumennya di Pangkalan pengetahuan saya.',

    /* Case: register */
    'All cases', 'Semua kes',
    'Every case follows a workflow, so anyone in the firm can see what is done, what comes next and when it is due.',
      'Setiap kes mengikut aliran kerja, supaya sesiapa sahaja dalam firma dapat melihat apa yang telah selesai, apa yang seterusnya dan bila tarikh akhirnya.',
    'Register a case', 'Daftar kes',
    'Register case', 'Daftar kes',
    'Workflow', 'Aliran kerja',
    'Progress', 'Kemajuan',
    'Next step', 'Langkah seterusnya',
    'No workflow', 'Tiada aliran kerja',
    'Not started', 'Belum bermula',
    'Overdue', 'Lewat',
    'All steps done', 'Semua langkah selesai',
    'Choose a workflow', 'Pilih aliran kerja',
    'No cases yet. Register the first case to start its workflow.', 'Belum ada kes. Daftar kes pertama untuk memulakan aliran kerjanya.',
    'A case gets a workflow to follow and a folder for its documents.', 'Setiap kes mendapat aliran kerja untuk diikuti dan folder untuk dokumennya.',
    'Client name', 'Nama klien',
    'Case name', 'Nama kes',
    'A short name you will recognise', 'Nama ringkas yang mudah anda kenali',
    'Type of matter', 'Jenis perkara',
    'We act for', 'Kami mewakili',
    'Workflow template', 'Templat aliran kerja',
    '(optional)', '(pilihan)',
    'For example, Sessions Court, Kuala Lumpur', 'Contohnya, Mahkamah Sesyen, Kuala Lumpur',
    'Suggested from the type of matter and the side we act for. You can choose another.', 'Dicadangkan berdasarkan jenis perkara dan pihak yang kami wakili. Anda boleh memilih yang lain.',
    'No template matches yet. Choose one, or add the workflow later.', 'Belum ada templat yang sepadan. Pilih satu, atau tambah aliran kerja kemudian.',
    'No workflow for now', 'Tiada aliran kerja buat masa ini',
    'The case could not be saved. Check the connection, then try again.', 'Kes tidak dapat disimpan. Semak sambungan, kemudian cuba lagi.',
    'Civil', 'Sivil',
    'Criminal', 'Jenayah',
    'Conveyancing', 'Konveyansing',
    'Family', 'Keluarga',
    'Probate', 'Probet',
    'Corporate', 'Korporat',
    'Any type of matter', 'Sebarang jenis perkara',
    'Applicant side (plaintiff, petitioner, purchaser)', 'Pihak pemohon (plaintif, pempetisyen, pembeli)',
    'Respondent side (defendant, vendor)', 'Pihak responden (defendan, penjual)',
    'Either side', 'Mana-mana pihak',

    /* Case: one case and its workflow */
    'Client’s role', 'Peranan klien',
    'Started', 'Bermula',
    'Judgment', 'Penghakiman',
    'Delete case', 'Padam kes',
    'Parts of this case', 'Bahagian kes ini',
    'This case has no workflow yet. Choose a template and its steps appear here.', 'Kes ini belum ada aliran kerja. Pilih templat dan langkahnya akan muncul di sini.',
    'Start workflow', 'Mulakan aliran kerja',
    'There are no active templates. Add one under Settings, Templates.', 'Tiada templat aktif. Tambah satu di bawah Tetapan, Templat.',
    'Every step is done.', 'Semua langkah telah selesai.',
    'Stages of this case', 'Peringkat kes ini',
    'No stage', 'Tiada peringkat',
    'In progress', 'Sedang berjalan',
    'To do', 'Belum dibuat',
    'Done', 'Selesai',
    'Add a stage', 'Tambah peringkat',
    'Let the assistant put this workflow in order', 'Biar pembantu menyusun aliran kerja ini',
    'It reads the case folder, adds the steps this matter needs, links each document to its step and marks what the documents show is done. Its changes are listed in the chat, where you can undo them.',
    'Pembantu membaca folder kes, menambah langkah yang diperlukan, memautkan setiap dokumen kepada langkahnya dan menandakan apa yang dokumen tunjukkan sudah selesai. Perubahannya disenaraikan dalam chat, dan boleh dibuat asal di situ.',
    'Ask the assistant', 'Minta pembantu',
    'Open the case', 'Buka kes',
    'Undone. The workflow is as it was before this answer.', 'Dibuat asal. Aliran kerja kembali seperti sebelum jawapan ini.',
    'Undo these workflow changes?', 'Buat asal perubahan aliran kerja ini?',
    'Open the bundles', 'Buka ikatan',
    'Undone. The bundles are as they were before this answer.', 'Dibuat asal. Ikatan kembali seperti sebelum jawapan ini.',
    'No row is ticked as checked. Check each row against its document, then mark the bundle as final.', 'Tiada baris ditanda sebagai disemak. Semak setiap baris dengan dokumennya, kemudian tandakan ikatan sebagai muktamad.',
    'Undo these bundle changes?', 'Buat asal perubahan ikatan ini?',
    'Undo this registration?', 'Buat asal pendaftaran ini?',
    'Put these files back?', 'Masukkan semula fail ini?',
    'Put back', 'Masukkan semula',
    'Open the case folder', 'Buka folder kes',
    'The files are back in the case folder.', 'Fail telah dimasukkan semula ke folder kes.',
    'The files could not be put back. Check the connection, then try again.', 'Fail tidak dapat dimasukkan semula. Semak sambungan, kemudian cuba lagi.',
    'Undone. The files are back in the case folder.', 'Dibuat asal. Fail telah kembali ke folder kes.',
    'Kept for 30 days, so the files can be put back until then. A chat that already used a file keeps its copy.', 'Disimpan selama 30 hari, jadi fail boleh dimasukkan semula sehingga itu. Chat yang sudah menggunakan fail itu mengekalkan salinannya.',
    'The assistant removed a file from a case folder', 'Pembantu membuang fail daripada folder kes',
    'Undid the assistant’s removal of files', 'Membuat asal pembuangan fail oleh pembantu',
    'Take these documents out of the folder?', 'Keluarkan dokumen ini daripada folder?',
    'Take out', 'Keluarkan',
    'The documents are out of the case folder again.', 'Dokumen telah dikeluarkan semula daripada folder kes.',
    'The documents could not be taken out. Check the connection, then try again.', 'Dokumen tidak dapat dikeluarkan. Semak sambungan, kemudian cuba lagi.',
    'Undone. The documents are out of the case folder again and stay in this chat.', 'Dibuat asal. Dokumen telah dikeluarkan semula daripada folder kes dan kekal dalam chat ini.',
    'The documents are now kept with the case, and stay in this chat too.', 'Dokumen kini disimpan bersama kes, dan kekal dalam chat ini juga.',
    'The assistant put a file in a case folder', 'Pembantu memasukkan fail ke folder kes',
    'Undid the assistant’s filing of documents', 'Membuat asal pemfailan dokumen oleh pembantu',
    'Undo registration', 'Buat asal pendaftaran',
    'The registration was undone.', 'Pendaftaran telah dibuat asal.',
    'The registration could not be undone. Check the connection, then try again.', 'Pendaftaran tidak dapat dibuat asal. Semak sambungan, kemudian cuba lagi.',
    'The assistant registered a case', 'Pembantu mendaftar kes',
    'Undid the assistant’s case registration', 'Membuat asal pendaftaran kes oleh pembantu',
    'Check the client, the role and the workflow on the Case screen. This chat is now about the case.', 'Semak anak guam, peranan dan aliran kerja di skrin Kes. Chat ini kini mengenai kes tersebut.',
    'Undone. The case is no longer in the register, and its documents are back in this chat.', 'Dibuat asal. Kes tidak lagi dalam daftar, dan dokumennya kembali ke chat ini.',
    'No workflow yet', 'Belum ada aliran kerja',
    'The bundle changes were undone.', 'Perubahan ikatan telah dibuat asal.',
    'The assistant changed a bundle', 'Pembantu mengubah ikatan',
    'Undid the assistant’s bundle changes', 'Membuat asal perubahan ikatan oleh pembantu',
    'Workflow templates changed', 'Templat aliran kerja diubah',
    'Template changes undone', 'Perubahan templat dibuat asal',
    'Open the templates', 'Buka templat',
    'Undone. The templates are as they were before this answer.', 'Dibuat asal. Templat kembali seperti sebelum jawapan ini.',
    'Saved in Settings, Templates. Cases that have already started are not changed.', 'Disimpan dalam Tetapan, Templat. Kes yang sudah bermula tidak berubah.',
    'Undo these template changes?', 'Buat asal perubahan templat ini?',
    'The firm’s workflow templates go back to how they were before this answer. Cases that have already started are not changed.',
      'Templat aliran kerja firma kembali seperti sebelum jawapan ini. Kes yang sudah bermula tidak berubah.',
    'The template changes were undone.', 'Perubahan templat telah dibuat asal.',
    'The templates have been changed since this answer, so the answer’s changes cannot be undone in one go. Change the templates in Settings instead.',
      'Templat telah diubah selepas jawapan ini, jadi perubahan jawapan ini tidak boleh dibuat asal sekali gus. Ubah templat dalam Tetapan.',
    'Undo changes', 'Buat asal perubahan',
    'The workflow changes were undone.', 'Perubahan aliran kerja telah dibuat asal.',
    'The changes could not be undone. Check the connection, then try again.', 'Perubahan tidak dapat dibuat asal. Semak sambungan, kemudian cuba lagi.',
    'This case is no longer in the register.', 'Kes ini tiada lagi dalam daftar.',
    'These changes were already undone.', 'Perubahan ini sudah dibuat asal.',
    'Add stage', 'Tambah peringkat',
    'Adds the steps of another template to the end of this case, for example enforcement after judgment.',
      'Menambah langkah daripada templat lain ke penghujung kes ini, contohnya penguatkuasaan selepas penghakiman.',
    'Template to add', 'Templat untuk ditambah',
    'Not needed', 'Tidak perlu',
    'Waiting', 'Menunggu',
    'Appeal deadline from the judgment', 'Tarikh akhir rayuan dari penghakiman',
    'Undo', 'Buat asal',
    'Attach and mark done', 'Lampirkan dan tandakan selesai',
    'Generate document', 'Jana dokumen',
    'Generates a document', 'Menjana dokumen',
    'Generated a document', 'Menjana dokumen',
    'Document to generate', 'Dokumen untuk dijana',
    'Text of the document', 'Teks dokumen',
    'For example, the firm\'s letter of appointment', 'Contohnya, surat pelantikan firma',
    'A case shows “Generate document” at this step and downloads this text as a Word file with its own names filled in. Write a field in curly brackets where a name belongs: {client}, {firm}, {firm_address}, {firm_phone}, {firm_email}, {case}, {case_number}, {court}, {role}, {lawyer}, {date}. Start a line with # for a centred heading. Leave a blank to fill by hand in square brackets.',
      'Kes menunjukkan “Jana dokumen” pada langkah ini dan memuat turun teks ini sebagai fail Word dengan nama kes itu sudah terisi. Tulis medan dalam kurungan kerawang di tempat nama diperlukan: {client}, {firm}, {firm_address}, {firm_phone}, {firm_email}, {case}, {case_number}, {court}, {role}, {lawyer}, {date}. Mulakan baris dengan # untuk tajuk di tengah. Tinggalkan ruang kosong untuk diisi dengan tangan dalam kurungan siku.',
    'Mark done', 'Tandakan selesai',
    'Outcome of this step', 'Hasil langkah ini',
    'Court that gave the judgment', 'Mahkamah yang memberi penghakiman',
    'Choose the court level', 'Pilih peringkat mahkamah',
    'Subordinate Court', 'Mahkamah Rendah',
    'High Court', 'Mahkamah Tinggi',
    'Court of Appeal', 'Mahkamah Rayuan',
    'What was the outcome?', 'Apakah hasilnya?',
    'Save and mark done', 'Simpan dan tandakan selesai',
    'No deadline', 'Tiada tarikh akhir',
    'Optional', 'Pilihan',
    'Attachment required', 'Lampiran diperlukan',
    'Records the judgment', 'Merekodkan penghakiman',
    'Appeal deadline from judgment', 'Tarikh akhir rayuan dari penghakiman',
    'People on this case', 'Pengguna dalam kes ini',
    'Tick the staff who work on this case. Admins, partners and whoever registered the case can always open it.',
      'Tandakan staf yang mengendalikan kes ini. Admin, rakan kongsi dan orang yang mendaftarkan kes sentiasa boleh membukanya.',
    'There are no other staff to add. Admins add people in Settings, on the People tab.', 'Tiada staf lain untuk ditambah. Admin menambah pengguna di Tetapan, pada tab Pengguna.',
    'Save', 'Simpan',

    /* Case: bundles */
    'Bundles of documents', 'Ikatan dokumen',
    'Pick documents from the case folder and put them in order. Each row gets a description, a date and its pages; you check them, and the cover and index are made with continuous page numbers.',
      'Pilih dokumen daripada folder kes dan susun mengikut turutan. Setiap baris diberi keterangan, tarikh dan muka suratnya; anda menyemaknya, dan muka depan serta indeks dibuat dengan nombor muka surat berterusan.',
    'New bundle', 'Ikatan baharu',
    'Bundle', 'Ikatan',
    'Documents', 'Dokumen',
    'Pages', 'Muka surat',
    'No bundles yet. Start one and choose its documents from the case folder.', 'Belum ada ikatan. Mulakan satu dan pilih dokumennya daripada folder kes.',
    'Nothing is filed from here. Check every row, then mark the bundle as final.', 'Tiada apa-apa yang difailkan dari sini. Semak setiap baris, kemudian tandakan ikatan sebagai muktamad.',
    'Back to bundles', 'Kembali ke ikatan',
    'Kind of bundle', 'Jenis ikatan',
    'Volume', 'Jilid',
    'Court, as it appears on the cover', 'Mahkamah, seperti pada muka depan',
    'First party (plaintiff, petitioner)', 'Pihak pertama (plaintif, pempetisyen)',
    'Second party (defendant, respondent)', 'Pihak kedua (defendan, responden)',
    'Sort by part, then date', 'Susun mengikut bahagian, kemudian tarikh',
    'Sort by date', 'Susun mengikut tarikh',
    'Add from case folder', 'Tambah daripada folder kes',
    'No.', 'Bil.',
    'Document', 'Dokumen',
    'Date', 'Tarikh',
    'Part', 'Bahagian',
    'In the bundle', 'Dalam ikatan',
    'Checked', 'Disemak',
    'Move up', 'Alih ke atas',
    'Move down', 'Alih ke bawah',
    'Remove', 'Buang',
    'Parts follow what is agreed with the other side, so a lawyer sets them. Rows are kept in part order: A, B, C, then rows with no part.',
      'Bahagian mengikut apa yang dipersetujui dengan pihak lawan, jadi peguam yang menetapkannya. Baris disusun mengikut turutan bahagian: A, B, C, kemudian baris tanpa bahagian.',
    'No documents yet. Add them from the case folder.', 'Belum ada dokumen. Tambah daripada folder kes.',
    'Mark as final', 'Tandakan muktamad',
    'Download the whole bundle (PDF)', 'Muat turun keseluruhan ikatan (PDF)',
    'Download cover and index (Word)', 'Muat turun muka depan dan indeks (Word)',
    'The whole bundle downloads as one PDF: the cover and index, then every document in this order, with the page number at the foot of each page. It takes PDFs and pictures; save a Word or Excel file as a PDF first. The cover and index alone download as a Word file.',
      'Keseluruhan ikatan dimuat turun sebagai satu PDF: muka depan dan indeks, kemudian setiap dokumen mengikut turutan ini, dengan nombor muka surat di kaki setiap halaman. Ia menerima PDF dan gambar; simpan fail Word atau Excel sebagai PDF dahulu. Muka depan dan indeks sahaja dimuat turun sebagai fail Word.',
    'Preview of the cover and index', 'Pratonton muka depan dan indeks',
    'Preview', 'Pratonton',
    'Add documents first.', 'Tambah dokumen dahulu.',
    'Marked as final. Download the cover and index, then place the documents behind it in this order.',
      'Ditandakan muktamad. Muat turun muka depan dan indeks, kemudian susun dokumen di belakangnya mengikut turutan ini.',
    'Every row is checked. Ready to mark as final.', 'Semua baris telah disemak. Sedia untuk ditandakan muktamad.',
    'Getting ready.', 'Sedang bersedia.',
    'The bundle was not made.', 'Ikatan tidak dibuat.',
    'Writing the cover and index.', 'Menulis muka depan dan indeks.',
    'Numbering the pages.', 'Menomborkan muka surat.',
    'The bundle could not be made. Check the connection, then try again.', 'Ikatan tidak dapat dibuat. Semak sambungan, kemudian cuba lagi.',
    'Add documents from the case folder', 'Tambah dokumen daripada folder kes',
    'The assistant reads each one and suggests a description, date and page count for you to check.',
      'Pembantu membaca setiap satu dan mencadangkan keterangan, tarikh dan bilangan muka surat untuk anda semak.',
    'Add documents', 'Tambah dokumen',
    'Every file in the case folder is already in this bundle.', 'Setiap fail dalam folder kes sudah ada dalam ikatan ini.',
    'The case folder is empty. Upload the documents under My knowledge base first.', 'Folder kes kosong. Muat naik dokumen di bawah Pangkalan pengetahuan saya dahulu.',
    'The documents stay in the case folder. Only this bundle and its order are removed.', 'Dokumen kekal dalam folder kes. Hanya ikatan ini dan susunannya dibuang.',

    /* Settings: tabs and General */
    'Settings sections', 'Bahagian tetapan',
    'General', 'Umum',
    'Security', 'Keselamatan',
    'People', 'Pengguna',
    'Templates', 'Templat',
    'The firm’s details, how to reach it, and how dates and times are shown.', 'Butiran firma, cara menghubunginya, serta cara tarikh dan masa dipaparkan.',
    'Only the people who look after the firm’s settings can change these.', 'Hanya pengguna yang menguruskan tetapan firma boleh mengubahnya.',
    /* Settings, General: the letterhead beside the form, and the fields it draws on */
    'Line under the firm name', 'Baris di bawah nama firma',
    'For example, Advocates & Solicitors', 'Contohnya, Peguambela & Peguamcara',
    'How the firm describes itself on its letterhead.', 'Cara firma memperkenalkan dirinya pada kepala surat.',
    'Office hours', 'Waktu pejabat',
    'For example, Monday to Friday, 9:00 AM to 5:30 PM', 'Contohnya, Isnin hingga Jumaat, 9:00 AM hingga 5:30 PM',
    'Letters and documents', 'Surat dan dokumen',
    'How the assistant heads and signs the letters it drafts for the firm.', 'Cara pembantu mengepalai dan menandatangani surat yang didrafnya untuk firma.',
    'The firm’s reference', 'Rujukan firma',
    'For example, ARM/LIT/{year}/{no}', 'Contohnya, ARM/LIT/{year}/{no}',
    'The form of “Our ref” on a letter. {year} becomes the year; {no} is left for you to fill in.', 'Bentuk “Ruj. kami” pada surat. {year} menjadi tahun; {no} dibiarkan untuk anda isi.',
    'Letters are signed by', 'Surat ditandatangani oleh',
    'The name under a letter, unless the draft is for someone else.', 'Nama di bawah surat, kecuali draf itu untuk orang lain.',
    'Title under the signature', 'Jawatan di bawah tandatangan',
    'For example, Advocate & Solicitor', 'Contohnya, Peguambela & Peguamcara',
    'Lawyers named on the letterhead', 'Peguam yang dinamakan pada kepala surat',
    'One name on each line, with qualifications if the letterhead shows them', 'Satu nama pada setiap baris, dengan kelayakan jika kepala surat memaparkannya',
    'Letterhead', 'Kepala surat',
    'Letterhead preview', 'Pratonton kepala surat',
    'The details the assistant has for a letter, as you type them. One it does not have appears in [square brackets] in its drafts.',
      'Butiran yang ada pada pembantu untuk sepucuk surat, semasa anda menaipnya. Butiran yang tiada padanya muncul dalam [kurungan siku] dalam drafnya.',
    'Firm profile', 'Profil firma',
    'Not filled in yet. Press one to go to its field.', 'Belum diisi. Tekan satu untuk pergi ke medannya.',
    'The assistant has every detail a letter needs.', 'Pembantu mempunyai setiap butiran yang diperlukan oleh sepucuk surat.',
    '[Firm name]', '[Nama firma]',
    '[Line under the firm name]', '[Baris di bawah nama firma]',
    '[Address]', '[Alamat]',
    '[Phone number]', '[Nombor telefon]',
    '[The firm’s reference]', '[Rujukan firma]',
    '[Name of the signatory]', '[Nama penandatangan]',
    '[Title]', '[Jawatan]',
    'Our ref', 'Ruj. kami',
    'Yours faithfully,', 'Yang benar,',
    /* My knowledge base: the tabs that count what each part holds */
    'Federal, Sabah and Sarawak', 'Persekutuan, Sabah dan Sarawak',
    'All checked by the firm', 'Semua telah disemak oleh firma',
    'None yet', 'Belum ada',
    'Loading…', 'Memuatkan…',
    'Could not be loaded', 'Tidak dapat dimuatkan',
    'Could not be checked', 'Tidak dapat disemak',
    'Checked at the publisher', 'Disemak di laman penerbit',
    'Federal Acts, the laws of Sabah and the laws of Sarawak, kept on the firm’s server.', 'Akta Persekutuan, undang-undang Sabah dan undang-undang Sarawak, disimpan di pelayan firma.',
    /* Chat history as a table, and Home's list of what each case needs next */
    'All chats', 'Semua chat',
    'Questions', 'Soalan',
    'Open a past chat to carry on where you stopped. The search looks at the titles and at the questions asked in each chat.', 'Buka chat lama untuk sambung dari tempat anda berhenti. Carian melihat tajuk dan soalan yang ditanya dalam setiap chat.',
    'Last asked', 'Kali terakhir ditanya',
    'Earlier part archived', 'Bahagian awal diarkibkan',
    'Due next', 'Perlu dibuat seterusnya',
    'All cases', 'Semua kes',
    'The next step of each case, the most pressing first.', 'Langkah seterusnya bagi setiap kes, yang paling mendesak dahulu.',
    'No case is registered yet. Register one under Case, and its next step and deadline appear here.', 'Belum ada kes didaftarkan. Daftarkan satu di bawah Kes, dan langkah seterusnya serta tarikh akhirnya akan muncul di sini.',
    'No workflow chosen yet', 'Aliran kerja belum dipilih',
    'Ask about this case', 'Tanya tentang kes ini',
    'Open this provision', 'Buka peruntukan ini',
    'Open this file', 'Buka fail ini',
    'Company information', 'Maklumat firma',
    'Appears on the letters, drafts and messages the assistant writes.', 'Dipaparkan pada surat, draf dan mesej yang ditulis oleh pembantu.',
    'Firm name', 'Nama firma',
    'BC registration no.', 'No. pendaftaran Majlis Peguam',
    'The firm’s Bar Council registration.', 'Pendaftaran firma dengan Majlis Peguam.',
    'SST registration no.', 'No. pendaftaran SST',
    'Tax identification no. (TIN)', 'No. pengenalan cukai (TIN)',
    'Needed on e-Invoices.', 'Diperlukan pada e-Invois.',
    'Type of firm', 'Jenis firma',
    'Choose a type', 'Pilih jenis',
    'Sole proprietorship', 'Milikan tunggal',
    'Partnership', 'Perkongsian',
    'Limited liability partnership', 'Perkongsian liabiliti terhad',
    'Address', 'Alamat',
    'Postcode', 'Poskod',
    'City', 'Bandar',
    'State', 'Negeri',
    'Choose a state', 'Pilih negeri',
    'Contact', 'Perhubungan',
    'How clients and the courts reach the firm.', 'Cara klien dan mahkamah menghubungi firma.',
    'Email address', 'Alamat e-mel',
    'Phone number', 'Nombor telefon',
    'Fax no.', 'No. faks',
    'WhatsApp no.', 'No. WhatsApp',
    'Used in messages drafted for clients.', 'Digunakan dalam mesej yang didraf untuk klien.',
    'Contact person', 'Pegawai untuk dihubungi',
    'The name clients should ask for.', 'Nama yang patut dicari oleh klien.',
    'Website', 'Laman web',
    'Date and time', 'Tarikh dan masa',
    'How dates and times are shown across the app and in drafts.', 'Cara tarikh dan masa dipaparkan di seluruh aplikasi dan dalam draf.',
    'Time zone', 'Zon waktu',
    'Date format', 'Format tarikh',
    'Time format', 'Format masa',
    '12-hour (2:30 PM)', '12 jam (2:30 PM)',
    '24-hour (14:30)', '24 jam (14:30)',
    'Week starts on', 'Minggu bermula pada',
    'Monday', 'Isnin',
    'Sunday', 'Ahad',
    'Working days', 'Hari bekerja',
    'Used for the deadlines in case workflows. A due date that falls on a day off moves to the next working day.',
      'Digunakan untuk tarikh akhir dalam aliran kerja kes. Tarikh akhir yang jatuh pada hari cuti dianjak ke hari bekerja berikutnya.',
    'Weekend days', 'Hari hujung minggu',
    'Saturday and Sunday', 'Sabtu dan Ahad',
    'Friday and Saturday', 'Jumaat dan Sabtu',
    'Public holidays', 'Cuti umum',
    'Add', 'Tambah',
    'No public holidays added yet.', 'Belum ada cuti umum ditambah.',
    'Language', 'Bahasa',
    'The language of menus and buttons. Answers follow the AI tab.', 'Bahasa menu dan butang. Bahasa jawapan mengikut tab AI.',
    'Interface language', 'Bahasa antara muka',
    'English', 'Bahasa Inggeris',
    'Applies to everyone, the next time each person opens the app.', 'Berkuat kuasa untuk semua orang, apabila masing-masing membuka aplikasi selepas ini.',
    'Save changes', 'Simpan perubahan',
    '* Required', '* Wajib diisi',
    'Unsaved changes', 'Perubahan belum disimpan',
    'Not saved. Fix the marked field first.', 'Tidak disimpan. Betulkan medan yang ditanda dahulu.',
    'Nothing has changed', 'Tiada perubahan',
    'Saving', 'Menyimpan',
    'Saved', 'Disimpan',
    'Not saved.', 'Tidak disimpan.',
    'Check the connection, then try again.', 'Semak sambungan, kemudian cuba lagi.',
    'Enter the firm name.', 'Masukkan nama firma.',
    'Enter an email address like name@firm.com.', 'Masukkan alamat e-mel seperti nama@firma.com.',

    /* Settings: Security */
    'Sign-in rules, who can open what, backups and maintenance.', 'Peraturan log masuk, siapa boleh membuka apa, sandaran dan penyelenggaraan.',
    'Your sign-in', 'Log masuk anda',
    'These are yours alone. They take effect at once, without Save.', 'Ini untuk anda sahaja. Perubahan berkuat kuasa serta-merta, tanpa perlu Simpan.',
    'Two-step verification', 'Pengesahan dua langkah',
    'Optional. When on, your sign-in also asks for a code from an authenticator app on your phone.',
      'Pilihan. Apabila dihidupkan, log masuk anda turut meminta kod daripada aplikasi pengesah pada telefon anda.',
    'On. Your sign-in asks for a code from the authenticator app on your phone.', 'Hidup. Log masuk anda meminta kod daripada aplikasi pengesah pada telefon anda.',
    'Recovery codes', 'Kod pemulihan',
    'Single-use codes for signing in when your phone is not with you.', 'Kod sekali guna untuk log masuk apabila telefon tiada bersama anda.',
    'Show recovery codes', 'Tunjukkan kod pemulihan',
    'Password', 'Kata laluan',
    'Changing it signs you out on your other devices.', 'Apabila ditukar, anda dilog keluar daripada peranti lain.',
    'Change password', 'Tukar kata laluan',
    'This device', 'Peranti ini',
    'Signed in.', 'Telah log masuk.',
    'Signed-in devices', 'Peranti yang log masuk',
    'Ends every session, including this one.', 'Menamatkan setiap sesi, termasuk sesi ini.',
    'Sign out everywhere', 'Log keluar di semua peranti',
    'Only the people who look after the firm’s settings can change what is below.', 'Hanya pengguna yang menguruskan tetapan firma boleh mengubah perkara di bawah.',
    'Sign-in rules', 'Peraturan log masuk',
    'For everyone in the firm.', 'Untuk semua orang dalam firma.',
    'Sign out when idle for', 'Log keluar apabila tidak aktif selama',
    'Shortest password allowed', 'Kata laluan terpendek dibenarkan',
    'Applies to passwords set from now on.', 'Terpakai untuk kata laluan yang ditetapkan mulai sekarang.',
    'Access', 'Akses',
    'Who can open what.', 'Siapa boleh membuka apa.',
    'Who can open a case folder', 'Siapa boleh membuka folder kes',
    'Everyone in the firm', 'Semua orang dalam firma',
    'Only people added to the case', 'Hanya pengguna yang ditambah pada kes',
    'With the second choice, a case is open to its people, whoever registered it, the partners and the admins. Add people from the case’s own screen.',
      'Dengan pilihan kedua, kes boleh dibuka oleh penggunanya, orang yang mendaftarkannya, rakan kongsi dan admin. Tambah pengguna dari skrin kes itu sendiri.',
    'Who can change settings', 'Siapa boleh mengubah tetapan',
    'Admins only', 'Admin sahaja',
    'Admins and partners', 'Admin dan rakan kongsi',
    'Covers this screen, the workflow templates, the log and backups. Only admins add and change people.',
      'Meliputi skrin ini, templat aliran kerja, log dan sandaran. Hanya admin boleh menambah dan mengubah pengguna.',
    'Maintenance', 'Penyelenggaraan',
    'Backups, storage and planned downtime.', 'Sandaran, storan dan waktu henti terancang.',
    'Maintenance mode', 'Mod penyelenggaraan',
    'Everyone sees the notice, and only the people who look after the settings can ask questions while this is on.',
      'Semua orang melihat notis, dan hanya pengguna yang menguruskan tetapan boleh bertanya soalan semasa mod ini dihidupkan.',
    'Notice shown during maintenance', 'Notis yang dipaparkan semasa penyelenggaraan',
    'The assistant is being updated. Please try again shortly.', 'Pembantu sedang dikemas kini. Sila cuba lagi sebentar lagi.',
    'Automatic backup', 'Sandaran automatik',
    'Every day, 2:00 AM', 'Setiap hari, 2:00 AM',
    'Every Sunday, 2:00 AM', 'Setiap Ahad, 2:00 AM',
    'Off', 'Mati',
    'On', 'Hidup',
    'The newest 7 backups are kept on the server.', '7 sandaran terbaharu disimpan pada pelayan.',
    'Keep chat history for', 'Simpan sejarah chat selama',
    'Until someone deletes it', 'Sehingga seseorang memadamnya',
    'A chat older than this, counted from its last question, is deleted for good.', 'Chat yang lebih lama daripada ini, dikira dari soalan terakhirnya, dipadam selama-lamanya.',
    /* Settings, AI: the check of the law library against the publishers */
    'Law library updates', 'Kemas kini pustaka undang-undang',
    'Checks every law in the library against the official website its text was taken from.', 'Menyemak setiap undang-undang dalam pustaka dengan laman web rasmi tempat teksnya diambil.',
    'Automatic check', 'Semakan automatik',
    'Every month', 'Setiap bulan',
    'Every week', 'Setiap minggu',
    'Runs by itself on the server. It needs the server’s scheduler.', 'Berjalan sendiri di pelayan. Ia memerlukan penjadual pelayan.',
    'What the check does', 'Apa yang dibuat oleh semakan ini',
    'It asks each publisher whether the file a law’s text was taken from is still the one it publishes. A law found changed is marked, and the assistant says so when it cites that law. The check does not rewrite a text: new texts arrive with an update of the application.',
      'Ia bertanya kepada setiap penerbit sama ada fail tempat teks sesuatu undang-undang diambil masih fail yang diterbitkannya. Undang-undang yang didapati berubah ditanda, dan pembantu memaklumkannya apabila memetik undang-undang itu. Semakan ini tidak menulis semula teks: teks baharu tiba bersama kemas kini aplikasi.',
    'Check for updates', 'Semak kemas kini',
    'How far the check has got', 'Sejauh mana semakan sudah berjalan',
    'Putting the new law texts into the library. This takes a minute or two.', 'Sedang memasukkan teks undang-undang baharu ke dalam pustaka. Ini mengambil masa seminit dua.',
    'Law changed at the publisher', 'Undang-undang yang berubah di laman penerbit',
    'What the check found', 'Apa yang ditemui semakan',
    'Publisher’s website', 'Laman web penerbit',
    'Changed at the publisher', 'Berubah di laman penerbit',
    'Clear the mark', 'Padam tanda',
    'Do this once you have compared the library’s text with the publisher’s and it is still right. The assistant stops saying that this text may be out of date, and later checks compare with the publisher’s file as it is now.',
      'Lakukan ini selepas anda membandingkan teks pustaka dengan teks penerbit dan ia masih betul. Pembantu berhenti memaklumkan bahawa teks ini mungkin sudah lapuk, dan semakan seterusnya membandingkan dengan fail penerbit seperti keadaannya sekarang.',
    'The mark could not be cleared. Check the connection, then try again.', 'Tanda itu tidak dapat dipadam. Semak sambungan, kemudian cuba lagi.',
    'This law is not marked as changed.', 'Undang-undang ini tidak ditanda sebagai berubah.',
    'The file this text was taken from is no longer on the publisher’s website, so this text cannot be checked.', 'Fail tempat teks ini diambil tidak lagi ada di laman web penerbit, jadi teks ini tidak dapat disemak.',
    'The law library has been checked: no law has changed at the publisher.', 'Pustaka undang-undang telah disemak: tiada undang-undang yang berubah di laman penerbit.',
    'The check has been stopped. What it found so far is kept.', 'Semakan telah dihentikan. Apa yang ditemui setakat ini disimpan.',
    'The check could not be started. Check the connection, then try again.', 'Semakan tidak dapat dimulakan. Semak sambungan, kemudian cuba lagi.',
    'The state of the check could not be read. Check the connection, then open this tab again.', 'Keadaan semakan tidak dapat dibaca. Semak sambungan, kemudian buka tab ini semula.',
    'The new law texts could not be put into the library. Try again, or run “php artisan laws:import” on the server.', 'Teks undang-undang baharu tidak dapat dimasukkan ke dalam pustaka. Cuba lagi, atau jalankan “php artisan laws:import” di pelayan.',
    'The law library is being checked. Open Settings to see how far it has got.', 'Pustaka undang-undang sedang disemak. Buka Tetapan untuk melihat kemajuannya.',
    'The law library is empty. Update the library first.', 'Pustaka undang-undang kosong. Kemas kini pustaka dahulu.',
    /* What a check found, as the server words it */
    'No address at the publisher is recorded for this text, so it is not checked automatically.', 'Tiada alamat di laman penerbit direkodkan untuk teks ini, jadi ia tidak disemak secara automatik.',
    'Sarawak LawNet no longer lists the file this text was taken from. It may have published a new text.', 'Sarawak LawNet tidak lagi menyenaraikan fail tempat teks ini diambil. Ia mungkin telah menerbitkan teks baharu.',
    'The publisher’s website did not answer.', 'Laman web penerbit tidak menjawab.',
    'The publisher’s page for this law links no file now.', 'Halaman penerbit untuk undang-undang ini tidak lagi memautkan sebarang fail.',
    'The file this text was taken from is no longer at its address on the publisher’s website. It may have published a new text.', 'Fail tempat teks ini diambil tidak lagi berada di alamatnya di laman web penerbit. Ia mungkin telah menerbitkan teks baharu.',
    'The publisher’s website gives neither the size nor the date of the file, so nothing can be compared.', 'Laman web penerbit tidak memberikan saiz mahupun tarikh fail itu, jadi tiada apa yang boleh dibandingkan.',
    'Last backup', 'Sandaran terakhir',
    'Checking.', 'Sedang menyemak.',
    'Back up now', 'Buat sandaran sekarang',
    'Backed up', 'Sandaran siap',
    'Backing up. With many files this takes a minute or two.', 'Sedang membuat sandaran. Dengan fail yang banyak, ini mengambil masa seminit dua.',
    'No backup has been made yet.', 'Belum ada sandaran dibuat.',
    'The backup could not be made. Check the connection, then try again.', 'Sandaran tidak dapat dibuat. Semak sambungan, kemudian cuba lagi.',
    'Storage', 'Storan',
    'Storage used', 'Storan digunakan',
    'About', 'Perihal',
    'Which build of the app this is.', 'Versi aplikasi yang sedang digunakan.',
    'Chats, cases, files, people and settings are kept in the firm’s own database on this server.',
      'Chat, kes, fail, pengguna dan tetapan disimpan dalam pangkalan data firma sendiri pada pelayan ini.',
    'Change password', 'Tukar kata laluan',
    'Password you use now', 'Kata laluan semasa',
    'New password', 'Kata laluan baharu',
    'New password again', 'Kata laluan baharu sekali lagi',
    'The password could not be changed. Check the connection, then try again.', 'Kata laluan tidak dapat ditukar. Semak sambungan, kemudian cuba lagi.',
    'Your password is changed. Your other devices were signed out.', 'Kata laluan anda telah ditukar. Peranti lain anda telah dilog keluar.',
    'Turn on two-step verification', 'Hidupkan pengesahan dua langkah',
    'Open an authenticator app on your phone, such as Google Authenticator or Microsoft Authenticator, and scan this code. Then enter the 6 digits the app shows.',
      'Buka aplikasi pengesah pada telefon anda, seperti Google Authenticator atau Microsoft Authenticator, dan imbas kod ini. Kemudian masukkan 6 digit yang dipaparkan oleh aplikasi.',
    'QR code for the authenticator app', 'Kod QR untuk aplikasi pengesah',
    'Cannot scan? Type this key into the app:', 'Tidak dapat mengimbas? Taip kunci ini ke dalam aplikasi:',
    'Code from the app', 'Kod daripada aplikasi',
    'Turn on', 'Hidupkan',
    'Turn off', 'Matikan',
    'Two-step verification could not be started. Check the connection, then try again.', 'Pengesahan dua langkah tidak dapat dimulakan. Semak sambungan, kemudian cuba lagi.',
    'Turn off two-step verification?', 'Matikan pengesahan dua langkah?',
    'After this, your sign-in asks for your password only.', 'Selepas ini, log masuk anda hanya meminta kata laluan.',
    'It could not be turned off. Check the connection, then try again.', 'Ia tidak dapat dimatikan. Semak sambungan, kemudian cuba lagi.',
    'The code could not be checked. Check the connection, then try again.', 'Kod tidak dapat disemak. Semak sambungan, kemudian cuba lagi.',
    'Two-step verification is on. Save these codes now: each signs you in once if your phone is not with you.',
      'Pengesahan dua langkah telah dihidupkan. Simpan kod ini sekarang: setiap satu membolehkan anda log masuk sekali jika telefon tiada bersama anda.',
    'Each code signs you in once when you cannot use your authenticator app. Keep them somewhere safe, away from this computer.',
      'Setiap kod membolehkan anda log masuk sekali apabila aplikasi pengesah tidak dapat digunakan. Simpan di tempat yang selamat, jauh daripada komputer ini.',
    'Create new codes', 'Cipta kod baharu',
    'No codes are left. Create new codes.', 'Tiada kod yang tinggal. Cipta kod baharu.',
    'Enter your password to see the codes that are left.', 'Masukkan kata laluan anda untuk melihat kod yang masih tinggal.',
    'Show codes', 'Tunjukkan kod',
    'The codes could not be loaded. Check the connection, then try again.', 'Kod tidak dapat dimuatkan. Semak sambungan, kemudian cuba lagi.',
    'New codes could not be made. Check the connection, then try again.', 'Kod baharu tidak dapat dibuat. Semak sambungan, kemudian cuba lagi.',
    'New codes created. The old ones no longer work.', 'Kod baharu telah dicipta. Kod lama tidak lagi berfungsi.',
    'Create new recovery codes', 'Cipta kod pemulihan baharu',
    'The codes you have now stop working. Enter your password to go on.', 'Kod yang anda ada sekarang tidak akan berfungsi lagi. Masukkan kata laluan anda untuk meneruskan.',
    'Create codes', 'Cipta kod',
    'Your password', 'Kata laluan anda',
    'Continue', 'Teruskan',
    'Enter your password.', 'Masukkan kata laluan anda.',

    /* Settings: AI */
    'The model behind the assistant, what it may answer, and the working rules it follows.', 'Model di sebalik pembantu, perkara yang boleh dijawabnya, dan peraturan kerja yang diikutinya.',
    'Connection', 'Sambungan',
    'The AI service behind the assistant.', 'Perkhidmatan AI di sebalik pembantu.',
    'Claude API key', 'Kunci API Claude',
    'The key is kept in the .env file on the server and is never shown here.', 'Kunci disimpan dalam fail .env pada pelayan dan tidak pernah dipaparkan di sini.',
    'This copy uses the sample assistant, not Claude. Its answers are examples only.', 'Salinan ini menggunakan pembantu contoh, bukan Claude. Jawapannya hanyalah contoh.',
    'Not connected. Add the Claude API key to the .env file on the server.', 'Tidak disambungkan. Tambah kunci API Claude pada fail .env di pelayan.',
    'Monthly spending limit', 'Had perbelanjaan bulanan',
    'No limit', 'Tiada had',
    'The assistant stops answering for the month once this is reached.', 'Pembantu berhenti menjawab untuk bulan itu apabila had ini dicapai.',
    'Ringgit for one US dollar', 'Ringgit bagi satu dolar AS',
    'Claude is billed in US dollars. With a rate here, costs also show in ringgit. Update it when the rate moves.',
      'Claude dibilkan dalam dolar AS. Dengan kadar di sini, kos turut dipaparkan dalam ringgit. Kemas kini apabila kadar berubah.',
    'Spent this month', 'Perbelanjaan bulan ini',
    'Nothing yet this month.', 'Belum ada apa-apa bulan ini.',
    'Person', 'Pengguna',
    'Answers', 'Jawapan',
    'Scope', 'Skop',
    'What the assistant will and will not answer.', 'Perkara yang akan dan tidak akan dijawab oleh pembantu.',
    'Always on. The assistant declines questions on the law of other countries.', 'Sentiasa hidup. Pembantu tidak menjawab soalan tentang undang-undang negara lain.',
    'Source beside every point', 'Sumber di sebelah setiap perkara',
    'Always on. An answer with no source says so plainly.', 'Sentiasa hidup. Jawapan tanpa sumber akan menyatakannya dengan jelas.',
    'Read the attached case folder first', 'Baca folder kes yang dilampirkan dahulu',
    'Use the firm’s own documents before general sources.', 'Gunakan dokumen firma sendiri sebelum sumber umum.',
    'How the assistant works', 'Cara pembantu bekerja',
    'The working rules it follows in every chat.', 'Peraturan kerja yang diikutinya dalam setiap chat.',
    'When someone asks for a draft', 'Apabila seseorang meminta draf',
    'Write the draft at once, unless they ask to discuss first', 'Tulis draf serta-merta, melainkan mereka mahu berbincang dahulu',
    'Always ask the key questions before drafting', 'Sentiasa tanya soalan utama sebelum mendraf',
    'Always write the draft at once', 'Sentiasa tulis draf serta-merta',
    'Language of answers', 'Bahasa jawapan',
    'Same as the question', 'Sama seperti soalan',
    'Language of court documents', 'Bahasa dokumen mahkamah',
    'Bahasa Malaysia with English translation', 'Bahasa Malaysia dengan terjemahan bahasa Inggeris',
    'Bahasa Malaysia only', 'Bahasa Malaysia sahaja',
    'English only', 'Bahasa Inggeris sahaja',
    'Instructions for the assistant', 'Arahan untuk pembantu',
    'House style and standing rules, one per line.', 'Gaya firma dan peraturan tetap, satu bagi setiap baris.',
    'Note under the question box', 'Nota di bawah kotak soalan',
    'Long chats', 'Chat panjang',
    'What happens when a chat grows past what the AI can read at once.', 'Apa yang berlaku apabila chat melebihi apa yang boleh dibaca AI sekali gus.',
    'Archive the earlier part when a chat reaches', 'Arkibkan bahagian awal apabila chat mencapai',
    'The archived part stays in the chat. Anyone can open it, and the assistant can still look things up in it.',
      'Bahagian yang diarkibkan kekal dalam chat. Sesiapa pun boleh membukanya, dan pembantu masih boleh merujuknya.',
    'Keep files with the chat', 'Simpan fail bersama chat',
    'Always on. Every image and file pasted or uploaded is stored in the chat’s folder in My knowledge base.',
      'Sentiasa hidup. Setiap imej dan fail yang ditampal atau dimuat naik disimpan dalam folder chat di Pangkalan pengetahuan saya.',

    /* Settings: People */
    'Who can sign in, and what each may do. Nobody is deleted: turn an account off when someone leaves, and their name stays in the log.',
      'Siapa boleh log masuk, dan apa yang boleh dilakukan oleh setiap orang. Tiada sesiapa dipadam: matikan akaun apabila seseorang berhenti, dan namanya kekal dalam log.',
    'Add a person', 'Tambah pengguna',
    'Add person', 'Tambah pengguna',
    'Loading the people.', 'Memuatkan pengguna.',
    'The people could not be loaded. Check the connection, then open this tab again.', 'Pengguna tidak dapat dimuatkan. Semak sambungan, kemudian buka tab ini semula.',
    'Name', 'Nama',
    'Role', 'Peranan',
    'Account', 'Akaun',
    'Turned off', 'Dimatikan',
    'Staff', 'Staf',
    'Partner', 'Rakan kongsi',
    'They sign in with this email address and the password you set here. Tell them the password yourself; the app sends no email.',
      'Mereka log masuk dengan alamat e-mel ini dan kata laluan yang anda tetapkan di sini. Beritahu sendiri kata laluan itu kepada mereka kerana aplikasi tidak menghantar e-mel.',
    'They sign in with this email address and the password you set here. Tell them the password yourself: the app sends no email.',
      'Mereka log masuk dengan alamat e-mel ini dan kata laluan yang anda tetapkan di sini. Beritahu sendiri kata laluan itu kepada mereka kerana aplikasi tidak menghantar e-mel.',
    'Leave the password empty to keep the one they have. A new password signs them out everywhere.',
      'Biarkan kata laluan kosong untuk mengekalkan yang sedia ada. Kata laluan baharu akan melog keluar mereka di semua peranti.',
    'Admins add people and change every setting. Partners open every case. Staff open the cases they are on, when the firm limits case folders.',
      'Admin menambah pengguna dan mengubah semua tetapan. Rakan kongsi boleh membuka semua kes. Staf membuka kes yang mereka sertai, apabila firma mengehadkan folder kes.',
    'New password (optional)', 'Kata laluan baharu (pilihan)',
    'Do this when their phone is lost. They then sign in with their password only, and can turn it on again themselves.',
      'Lakukan ini apabila telefon mereka hilang. Mereka kemudian log masuk dengan kata laluan sahaja, dan boleh menghidupkannya semula sendiri.',
    'They are signed out everywhere and cannot sign in. Their chats and their name in the log stay. You can turn the account on again.',
      'Mereka dilog keluar di semua peranti dan tidak boleh log masuk. Chat dan nama mereka dalam log kekal. Anda boleh menghidupkan semula akaun itu.',
    'The account could not be turned off. Check the connection, then try again.', 'Akaun tidak dapat dimatikan. Semak sambungan, kemudian cuba lagi.',
    'The account could not be turned on. Check the connection, then try again.', 'Akaun tidak dapat dihidupkan. Semak sambungan, kemudian cuba lagi.',
    'This could not be saved. Check the connection, then try again.', 'Ini tidak dapat disimpan. Semak sambungan, kemudian cuba lagi.',

    /* Settings: Templates */
    'Workflow templates', 'Templat aliran kerja',
    'Checklists by type of matter and the side the firm acts for, with the time allowed for each step. Editing a template does not change cases that have already started. Weekend days and public holidays are set under General.',
      'Senarai semak mengikut jenis perkara dan pihak yang diwakili firma, dengan tempoh dibenarkan bagi setiap langkah. Mengedit templat tidak mengubah kes yang telah bermula. Hari hujung minggu dan cuti umum ditetapkan di bawah Umum.',
    'New template', 'Templat baharu',
    'Template', 'Templat',
    'Steps', 'Langkah',
    'Active', 'Aktif',
    'Inactive', 'Tidak aktif',
    'No templates yet. Create one, then add the steps a case of that kind follows.', 'Belum ada templat. Cipta satu, kemudian tambah langkah yang diikuti oleh kes jenis itu.',
    'Changes apply to cases that start this workflow from now on.', 'Perubahan terpakai untuk kes yang memulakan aliran kerja ini mulai sekarang.',
    'Back to templates', 'Kembali ke templat',
    'Suggest for type of matter', 'Cadangkan untuk jenis perkara',
    'A new case is offered this workflow when its type of matter and the side we act for match. “Any type of matter” makes it a stage that can be added to a running case.',
      'Kes baharu ditawarkan aliran kerja ini apabila jenis perkara dan pihak yang kami wakili sepadan. “Sebarang jenis perkara” menjadikannya peringkat yang boleh ditambah pada kes yang sedang berjalan.',
    'Description', 'Keterangan',
    'Can be chosen on cases.', 'Boleh dipilih untuk kes.',
    'Save details', 'Simpan butiran',
    'Add step', 'Tambah langkah',
    'Add a step', 'Tambah langkah',
    'Edit step', 'Edit langkah',
    'Save step', 'Simpan langkah',
    'Delete step', 'Padam langkah',
    'Stage', 'Peringkat',
    'Step', 'Langkah',
    'Time allowed', 'Tempoh dibenarkan',
    'Appeal deadline', 'Tarikh akhir rayuan',
    '14 days from a Subordinate Court judgment, 1 month from the High Court or Court of Appeal', '14 hari dari penghakiman Mahkamah Rendah, 1 bulan dari Mahkamah Tinggi atau Mahkamah Rayuan',
    'No steps yet. Add the first step of this workflow.', 'Belum ada langkah. Tambah langkah pertama aliran kerja ini.',
    'continues as planned', 'diteruskan seperti dirancang',
    'Opens', 'Membuka',
    'Skips', 'Melangkau',
    'none', 'tiada',
    'Add the other steps first.', 'Tambah langkah lain dahulu.',
    'For example, Defendan hadir', 'Contohnya, Defendan hadir',
    'Remove this outcome', 'Buang hasil ini',
    'For example, Pra-Tindakan', 'Contohnya, Pra-Tindakan',
    'Enter a name for the step.', 'Masukkan nama langkah.',
    'Guidance', 'Panduan',
    'Months', 'Bulan',
    'None', 'Tiada',
    'Plus days', 'Tambah hari',
    'Counted from', 'Dikira dari',
    'The day the workflow starts', 'Hari aliran kerja bermula',
    'after the workflow starts', 'selepas aliran kerja bermula',
    'Count working days only, skipping weekends and public holidays.', 'Kira hari bekerja sahaja, tanpa hujung minggu dan cuti umum.',
    'The due date is the start date, or the date the chosen step is marked done, plus the months and days. Months are calendar months. A due date on a weekend or public holiday moves to the next working day. Leave both empty for a step with no deadline.',
      'Tarikh akhir ialah tarikh mula, atau tarikh langkah yang dipilih ditandakan selesai, ditambah bulan dan hari. Bulan ialah bulan kalendar. Tarikh akhir yang jatuh pada hujung minggu atau cuti umum dianjak ke hari bekerja berikutnya. Biarkan kedua-duanya kosong untuk langkah tanpa tarikh akhir.',
    'Optional. Only some cases need this step.', 'Pilihan. Hanya sesetengah kes memerlukan langkah ini.',
    'Outcomes', 'Hasil',
    'When the step is marked done, staff choose one outcome. An outcome can open steps and skip steps that no longer apply. A step that an outcome opens waits, with no due date, until that outcome is chosen.',
      'Apabila langkah ditandakan selesai, staf memilih satu hasil. Sesuatu hasil boleh membuka langkah dan melangkau langkah yang tidak lagi berkenaan. Langkah yang dibuka oleh sesuatu hasil akan menunggu, tanpa tarikh akhir, sehingga hasil itu dipilih.',
    'Add outcome', 'Tambah hasil',
    'Records the court judgment. Asks for the result and the court level when marked done, and shows them on the case.',
      'Merekodkan penghakiman mahkamah. Meminta keputusan dan peringkat mahkamah apabila ditandakan selesai, dan memaparkannya pada kes.',
    'The due date is the Notice of Appeal deadline: 14 days from a Subordinate Court judgment, 1 month from the High Court or Court of Appeal. Until the judgment is recorded, the time allowed above applies.',
      'Tarikh akhir ialah tarikh akhir Notis Rayuan: 14 hari dari penghakiman Mahkamah Rendah, 1 bulan dari Mahkamah Tinggi atau Mahkamah Rayuan. Sehingga penghakiman direkodkan, tempoh dibenarkan di atas terpakai.',
    'Attachment', 'Lampiran',
    'A document must be uploaded to mark this step done.', 'Dokumen mesti dimuat naik untuk menandakan langkah ini selesai.',
    'What to attach', 'Apa yang perlu dilampirkan',
    'For example, the sealed writ', 'Contohnya, writ yang dimeteraikan',
    'Kind of document', 'Jenis dokumen',
    'Court document', 'Dokumen mahkamah',
    'Correspondence', 'Surat-menyurat',
    'Evidence', 'Bukti',
    'The file is saved to the case folder and linked to this step.', 'Fail disimpan ke folder kes dan dipautkan kepada langkah ini.',
    'Cases that already follow this workflow keep their steps. This cannot be undone.', 'Kes yang sudah mengikuti aliran kerja ini mengekalkan langkahnya. Tindakan ini tidak boleh dibuat asal.',
    'Other steps stop pointing to it: their time is counted from the start of the workflow, and outcomes no longer open or skip it.',
      'Langkah lain tidak lagi merujuk kepadanya: tempohnya dikira dari permulaan aliran kerja, dan hasil tidak lagi membuka atau melangkaunya.',
    'Enter a name for the template.', 'Masukkan nama templat.',
    /* Guidance in the built-in templates that names a button or a tab of this app. */
    'Boleh dijana daripada folder kes di tab Bundles.', 'Boleh dijana daripada folder kes di tab Ikatan.',
    'WSS, Garnishee, Saman Penghutang Penghakiman, Kebankrapan / Penggulungan. Guna “Add stage” untuk menambah langkah Penguatkuasaan Penghakiman.',
      'WSS, Garnishee, Saman Penghutang Penghakiman, Kebankrapan / Penggulungan. Guna “Tambah peringkat” untuk menambah langkah Penguatkuasaan Penghakiman.',
    'Tambah kepada workflow litigasi selepas penghakiman dengan butang “Add stage”. Semak tempoh dan borang dengan Kaedah-Kaedah Mahkamah 2012.',
      'Tambah kepada aliran kerja litigasi selepas penghakiman dengan butang “Tambah peringkat”. Semak tempoh dan borang dengan Kaedah-Kaedah Mahkamah 2012.',

    /* Settings: Log */
    'Who did what, and when. Sign-ins, chats, cases, files and changes to settings.', 'Siapa buat apa, dan bila. Log masuk, chat, kes, fail dan perubahan tetapan.',
    'Search the log', 'Cari dalam log',
    'Kind of activity', 'Jenis aktiviti',
    'All activity', 'Semua aktiviti',
    'Sign-in', 'Log masuk',
    'Download log', 'Muat turun log',
    'Loading the log.', 'Memuatkan log.',
    'The log could not be loaded. Check the connection, then open this tab again.', 'Log tidak dapat dimuatkan. Semak sambungan, kemudian buka tab ini semula.',
    'When', 'Bila',
    'Who', 'Siapa',
    'Kind', 'Jenis',
    'What happened', 'Apa yang berlaku',
    'Showing the newest 300. Search to narrow it down, or download the log for all of it.', 'Memaparkan 300 yang terbaharu. Cari untuk menyempitkannya, atau muat turun log untuk kesemuanya.',
    'No activity matches. Clear the search or choose “All activity”.', 'Tiada aktiviti yang sepadan. Kosongkan carian atau pilih “Semua aktiviti”.',
    'Unknown', 'Tidak diketahui',
    'System', 'Sistem',
    /* What the log says happened */
    'Asked a question', 'Bertanya soalan',
    'Stopped an answer', 'Menghentikan jawapan',
    'Archived the earlier part of a chat', 'Mengarkibkan bahagian awal chat',
    'Deleted a chat', 'Memadam chat',
    'Downloaded a draft', 'Memuat turun draf',
    'Uploaded a file', 'Memuat naik fail',
    'Deleted a file', 'Memadam fail',
    'Added a file to a case folder', 'Menambah fail ke folder kes',
    'Deleted a file from a case folder', 'Memadam fail daripada folder kes',
    'Registered a case', 'Mendaftar kes',
    'Deleted a case', 'Memadam kes',
    'Changed who is on a case', 'Mengubah pengguna dalam kes',
    'Started a workflow', 'Memulakan aliran kerja',
    'Added a stage', 'Menambah peringkat',
    'Completed a step', 'Menyelesaikan langkah',
    'Marked a bundle as final', 'Menandakan ikatan sebagai muktamad',
    'Downloaded a bundle as PDF', 'Memuat turun ikatan sebagai PDF',
    'Changed settings', 'Mengubah tetapan',
    'Changed the working days', 'Mengubah hari bekerja',
    'Added a workflow step', 'Menambah langkah aliran kerja',
    'Changed a workflow step', 'Mengubah langkah aliran kerja',
    'Deleted a workflow step', 'Memadam langkah aliran kerja',
    'Changed a workflow template', 'Mengubah templat aliran kerja',
    'Duplicated a workflow template', 'Menyalin templat aliran kerja',
    'Deleted a workflow template', 'Memadam templat aliran kerja',
    'The assistant changed the workflow templates', 'Pembantu mengubah templat aliran kerja',
    'Undid the assistant’s template changes', 'Membuat asal perubahan templat oleh pembantu',
    'Added a person', 'Menambah pengguna',
    'Changed a person', 'Mengubah pengguna',
    'Downloaded the activity log', 'Memuat turun log aktiviti',
    'Backup completed', 'Sandaran selesai',
    'Backup failed', 'Sandaran gagal',
    'Backup restored', 'Sandaran dipulihkan',
    'Downloaded a backup', 'Memuat turun sandaran',
    'Deleted old chats', 'Memadam chat lama',
    'Signed in', 'Log masuk',
    'Signed out', 'Log keluar',
    'Sign-in paused', 'Log masuk dijeda',
    'Sign-in refused', 'Log masuk ditolak',
    'Password changed', 'Kata laluan ditukar',
    'Turned on two-step verification', 'Menghidupkan pengesahan dua langkah',
    'Turned off two-step verification', 'Mematikan pengesahan dua langkah',
    'Created new recovery codes', 'Mencipta kod pemulihan baharu',
    'By the person', 'Oleh pengguna sendiri',
    'From the server', 'Dari pelayan',
    'Started by hand', 'Dimulakan secara manual',
    'Started from the server', 'Dimulakan dari pelayan',
    'The account is turned off', 'Akaun dimatikan',
    'Every device', 'Semua peranti',

    /* Sign-in pages */
    'Malaysian law assistant', 'Pembantu undang-undang Malaysia',
    'For the firm’s lawyers and staff only. Every sign-in is recorded in the activity log.', 'Untuk peguam dan staf firma sahaja. Setiap log masuk direkodkan dalam log aktiviti.',
    'Use the email address registered with the firm.', 'Gunakan alamat e-mel yang didaftarkan dengan firma.',
    'Show password', 'Tunjukkan kata laluan',
    'Hide password', 'Sembunyikan kata laluan',
    'Caps Lock is on.', 'Caps Lock sedang hidup.',
    'Keep me signed in on this device', 'Kekalkan log masuk saya pada peranti ini',
    'Leave this off on a shared computer.', 'Jangan tandakan pada komputer yang dikongsi.',
    'Enter your code', 'Masukkan kod anda',
    'Your password was right. Now enter the 6-digit code from your authenticator app.', 'Kata laluan anda betul. Sekarang masukkan kod 6 digit daripada aplikasi pengesah anda.',
    'Code', 'Kod',
    'No phone with you? Enter one of your recovery codes instead. Each works once.', 'Telefon tiada bersama anda? Masukkan salah satu kod pemulihan anda. Setiap kod hanya boleh digunakan sekali.',
    'Sign in as someone else', 'Log masuk sebagai orang lain',
    'Enter your email address.', 'Masukkan alamat e-mel anda.',
    'This account has been turned off. Ask an admin of the firm.', 'Akaun ini telah dimatikan. Hubungi admin firma.',
    'This account has been turned off.', 'Akaun ini telah dimatikan.',
    'That took too long. Sign in again.', 'Itu mengambil masa terlalu lama. Log masuk semula.',
    'Enter the code from your authenticator app.', 'Masukkan kod daripada aplikasi pengesah anda.',
    'That code is not right. Enter the 6 digits the app shows now, or one of your recovery codes.', 'Kod itu tidak betul. Masukkan 6 digit yang dipaparkan oleh aplikasi sekarang, atau salah satu kod pemulihan anda.',
    'You are signed out on every device.', 'Anda telah dilog keluar pada semua peranti.',
    'You have signed out.', 'Anda telah log keluar.',

    /* Messages from the server */
    'Enter the password you use now.', 'Masukkan kata laluan semasa anda.',
    'Enter a new password.', 'Masukkan kata laluan baharu.',
    'The two new passwords do not match.', 'Dua kata laluan baharu itu tidak sepadan.',
    'Choose a password different from the one you use now.', 'Pilih kata laluan yang berbeza daripada yang anda gunakan sekarang.',
    'Two-step verification is already on.', 'Pengesahan dua langkah sudah dihidupkan.',
    'Two-step verification is not on.', 'Pengesahan dua langkah belum dihidupkan.',
    'Enter the 6-digit code from the app.', 'Masukkan kod 6 digit daripada aplikasi.',
    'This took too long. Close this and turn two-step verification on again.', 'Ini mengambil masa terlalu lama. Tutup ini dan hidupkan pengesahan dua langkah sekali lagi.',
    'That code is not right. Enter the 6 digits the app shows now.', 'Kod itu tidak betul. Masukkan 6 digit yang dipaparkan oleh aplikasi sekarang.',
    'That password is not right.', 'Kata laluan itu tidak betul.',
    'Only an admin, a partner or the person who registered the case can change who is on it.', 'Hanya admin, rakan kongsi atau orang yang mendaftarkan kes boleh mengubah pengguna dalam kes itu.',
    'Give the case a name.', 'Berikan nama kepada kes.',
    'This is too large to save.', 'Ini terlalu besar untuk disimpan.',
    'This could not be read, so it was not saved.', 'Ini tidak dapat dibaca, jadi ia tidak disimpan.',
    'This is the only admin. Make someone else an admin first.', 'Ini satu-satunya admin. Jadikan orang lain admin dahulu.',
    'You cannot turn off your own account.', 'Anda tidak boleh mematikan akaun anda sendiri.',
    'Enter the person’s name.', 'Masukkan nama pengguna.',
    'Enter the email address they sign in with.', 'Masukkan alamat e-mel yang mereka gunakan untuk log masuk.',
    'Someone already signs in with that email address.', 'Seseorang sudah log masuk dengan alamat e-mel itu.',
    'Enter a password for them.', 'Masukkan kata laluan untuk mereka.',
    'These settings could not be read, so nothing was saved.', 'Tetapan ini tidak dapat dibaca, jadi tiada apa-apa yang disimpan.',
    'Enter how many ringgit one US dollar costs, so the limit can be counted.', 'Masukkan berapa ringgit bagi satu dolar AS, supaya had boleh dikira.',
    'Enter the rate as a number, for example 4.50.', 'Masukkan kadar sebagai nombor, contohnya 4.50.',
    'Enter the rate as ringgit for one US dollar, for example 4.50.', 'Masukkan kadar sebagai ringgit bagi satu dolar AS, contohnya 4.50.',
    'Enter the notice people see during maintenance.', 'Masukkan notis yang dilihat pengguna semasa penyelenggaraan.',
    'Only an admin can limit settings to admins.', 'Hanya admin boleh mengehadkan tetapan kepada admin.',
    'Only an admin of the firm can do this.', 'Hanya admin firma boleh melakukan ini.',
    'Only the people who look after the firm’s settings can do this.', 'Hanya pengguna yang menguruskan tetapan firma boleh melakukan ini.',
    'This server cannot make zip files. Ask the host to turn on the PHP zip extension.', 'Pelayan ini tidak dapat membuat fail zip. Minta pihak pengehosan menghidupkan sambungan zip PHP.',
    'The backup file could not be made. Check that storage/app is writable.', 'Fail sandaran tidak dapat dibuat. Pastikan storage/app boleh ditulis.',
    'The backup could not be written. The disk may be full.', 'Sandaran tidak dapat ditulis. Cakera mungkin penuh.',
    'That file could not be opened as a backup.', 'Fail itu tidak dapat dibuka sebagai sandaran.',
    'One of the files is no longer on the server. Remove it, attach it again, then ask.', 'Salah satu fail tidak lagi ada pada pelayan. Buang fail itu, lampirkan semula, kemudian tanya.',
    'One of the case folders no longer exists. Remove it, then ask again.', 'Salah satu folder kes tidak lagi wujud. Buang folder itu, kemudian tanya semula.',
    'The file did not arrive. It may be larger than the server accepts. Try again, or attach a smaller file.',
      'Fail tidak sampai. Saiznya mungkin lebih besar daripada yang diterima pelayan. Cuba lagi, atau lampirkan fail yang lebih kecil.',
    'This file is in a case folder. Delete it from the folder.', 'Fail ini berada dalam folder kes. Padam daripada folder itu.',
    'This file is part of a chat and stays with it.', 'Fail ini sebahagian daripada chat dan kekal bersamanya.',

    /* Confirm dialog */
    'Delete', 'Padam',

    /* The case bank */
    'Case bank', 'Bank kes',
    'Case law', 'Bank kes',
    'Before it cites case law, the assistant searches the firm’s case bank. It adds the cases it relies on from its own knowledge, marked as not checked, for a lawyer to check.', 'Sebelum memetik kes mahkamah, pembantu mencari dalam bank kes firma. Kes yang disandarkannya daripada pengetahuannya sendiri ditambah dengan tanda belum disemak, untuk disemak oleh peguam.',
    'What the assistant works from: the documents of each case, the text of the law, the firm’s own way of drafting, and the court decisions it relies on.', 'Bahan kerja pembantu: dokumen setiap kes, teks undang-undang, cara firma sendiri menderaf, dan keputusan mahkamah yang disandarkan firma.',
    'Name of the case', 'Nama kes',
    'The parties, as reported', 'Pihak-pihak, seperti dilaporkan',
    'Citation', 'Petikan',
    'As in the law report', 'Seperti dalam laporan undang-undang',
    'Year decided', 'Tahun diputuskan',
    'Court', 'Mahkamah',
    'For example, Federal Court', 'Contohnya, Mahkamah Persekutuan',
    'Helps', 'Membantu',
    'Point it is used for', 'Isu yang disokongnya',
    'For example, Limitation: when time starts to run for a contract claim', 'Contohnya, Had masa: bila masa mula berjalan bagi tuntutan kontrak',
    'What the court decided', 'Apa yang diputuskan mahkamah',
    'Passages from the report', 'Petikan daripada laporan',
    'The words the firm quotes, each with its paragraph or page number', 'Ayat yang dipetik firma, setiap satu dengan nombor perenggan atau halaman',
    'Notes on using it', 'Nota cara menggunakannya',
    'How to use it, and how the other side may answer or distinguish it', 'Cara menggunakannya, dan cara pihak lawan mungkin menjawab atau membezakannya',
    'I have read this case in the law report, and what is written here is right.', 'Saya telah membaca kes ini dalam laporan undang-undang, dan apa yang ditulis di sini betul.',
    'Change or check', 'Ubah atau semak',
    'Save case', 'Simpan kes',
    'Add a case', 'Tambah kes',
    'Change or check this case', 'Ubah atau semak kes ini',
    'Plaintiff or claimant', 'Plaintif atau pihak menuntut',
    'Defendant or respondent', 'Defendan atau responden',
    'Added by the assistant and not checked yet', 'Ditambah oleh pembantu dan belum disemak',
    'Added by the assistant and not checked yet.', 'Ditambah oleh pembantu dan belum disemak.',
    'The court decisions this firm relies on, each with the point it is used for and the side it helps. The assistant searches here before it cites case law, and says which cases a lawyer has checked. A case it adds from its own knowledge is marked as not checked: read it in the law report, correct the entry, then tick it as checked.', 'Keputusan mahkamah yang disandarkan firma ini, setiap satu dengan isu yang disokongnya dan pihak yang dibantunya. Pembantu mencari di sini sebelum memetik kes mahkamah, dan menyatakan kes mana yang telah disemak peguam. Kes yang ditambahnya daripada pengetahuannya sendiri ditanda belum disemak: baca kes itu dalam laporan undang-undang, betulkan catatan, kemudian tandakan sebagai disemak.',
    'The case bank could not be loaded. Check the connection, then open this tab again.', 'Bank kes tidak dapat dimuatkan. Semak sambungan, kemudian buka tab ini semula.',
    'The case bank could not be loaded. Check the connection, then try again.', 'Bank kes tidak dapat dimuatkan. Semak sambungan, kemudian cuba lagi.',
    'Loading the case bank…', 'Memuatkan bank kes…',
    'No cases yet. Add the decisions the firm relies on most, or ask the assistant about a point of law: the cases it relies on are added here for you to check.', 'Belum ada kes. Tambah keputusan yang paling kerap disandarkan firma, atau tanya pembantu tentang sesuatu isu undang-undang: kes yang disandarkannya ditambah di sini untuk anda semak.',
    'Type a party’s name, a citation or a point of law', 'Taip nama pihak, petikan atau isu undang-undang',
    'Find a case', 'Cari kes',
    'Side it helps', 'Pihak yang dibantu',
    'Both sides', 'Kedua-dua pihak',
    'For the plaintiff', 'Untuk plaintif',
    'For the defendant', 'Untuk defendan',
    'Checked or not', 'Disemak atau belum',
    'Point', 'Isu',
    'No case matches. Clear the search, or add the case.', 'Tiada kes yang sepadan. Kosongkan carian, atau tambah kes itu.',
    'The assistant finds this case when it searches the bank for the point.', 'Pembantu menemui kes ini apabila mencari isu tersebut dalam bank.',
    'Not checked yet.', 'Belum disemak.',
    'The name, the citation and what the case decided may be wrong until a lawyer has read it in the law report.', 'Nama, petikan dan apa yang diputuskan kes ini mungkin salah sehingga seorang peguam membacanya dalam laporan undang-undang.',
    'The case was saved, and is recorded as checked by you.', 'Kes telah disimpan, dan direkodkan sebagai disemak oleh anda.',
    'The case was saved.', 'Kes telah disimpan.',
    'The case was added.', 'Kes telah ditambah.',
    'The case could not be deleted. Check the connection, then try again.', 'Kes tidak dapat dipadam. Semak sambungan, kemudian cuba lagi.',
    'This case is no longer in the case bank.', 'Kes ini tiada lagi dalam bank kes.',
    'The assistant no longer finds this case in the bank. This cannot be undone.', 'Pembantu tidak lagi menemui kes ini dalam bank. Tindakan ini tidak boleh dibuat asal.',
    'The firm’s case bank', 'Bank kes firma',
    'Checked by the firm', 'Disemak oleh firma',
    'In the bank, not checked yet', 'Dalam bank, belum disemak',
    'Added by this answer, to be checked', 'Ditambah oleh jawapan ini, perlu disemak',
    'Give the name of the case, for example the parties.', 'Berikan nama kes, contohnya pihak-pihak.',
    'Say what point the case is used for.', 'Nyatakan isu yang disokong oleh kes ini.',
    'Say what the court decided.', 'Nyatakan apa yang diputuskan mahkamah.',
    'Give the year the case was decided.', 'Berikan tahun kes diputuskan.',
    'Give the year as a number, for example 2019.', 'Berikan tahun sebagai nombor, contohnya 2019.',
    'This case has been checked. Ask someone who looks after the settings to delete it.', 'Kes ini telah disemak. Minta seseorang yang menjaga tetapan untuk memadamnya.',

    /* Memories: case notes, the law library, the drafting guides */
    'Number', 'Nombor',
    'Previous', 'Sebelumnya',
    'Next', 'Seterusnya',
    'Memory', 'Memori',
    'What the assistant keeps and works from, besides the chat in front of it.', 'Apa yang pembantu simpan dan gunakan, selain chat di hadapannya.',
    'Law library', 'Pustaka undang-undang',
    'The assistant reads a provision in the firm’s law library before it says what the provision provides. Off: it answers from its own knowledge only.', 'Pembantu membaca peruntukan dalam pustaka undang-undang firma sebelum menyatakan apa yang diperuntukkan. Mati: ia menjawab daripada pengetahuannya sendiri sahaja.',
    'Case notes', 'Nota kes',
    'The assistant notes the key points of a case and keeps them up to date, so the next chat starts from them. Off: it reads the notes and only people change them.', 'Pembantu mencatat perkara penting sesuatu kes dan mengemas kininya, supaya chat seterusnya bermula daripadanya. Mati: ia membaca nota dan hanya orang yang mengubahnya.',
    'Drafting guides', 'Panduan drafting',
    'Before it drafts a document, the assistant reads the firm’s guide for that kind of document.', 'Sebelum menderaf dokumen, pembantu membaca panduan firma untuk jenis dokumen itu.',
    'Open case files only when needed', 'Buka fail kes hanya apabila perlu',
    'Off: every file of an imported case folder goes to the assistant, which is the most thorough. On: the first chat reads them all and describes each one; later chats get the descriptions and open only the files a question needs, which costs less on large folders.', 'Mati: setiap fail dalam folder kes yang diimport dihantar kepada pembantu, iaitu cara paling teliti. Hidup: chat pertama membaca semuanya dan menerangkan setiap satu; chat seterusnya menerima keterangan itu dan hanya membuka fail yang diperlukan oleh soalan, jadi kosnya lebih rendah untuk folder besar.',
    'Add a case note', 'Tambah nota kes',
    'Change this case note', 'Ubah nota kes ini',
    'The assistant reads the notes each time this case is brought into a chat.', 'Pembantu membaca nota ini setiap kali kes ini dibawa masuk ke dalam chat.',
    'Topic', 'Topik',
    'Note', 'Nota',
    'Save note', 'Simpan nota',
    'Add note', 'Tambah nota',
    'Facts', 'Fakta',
    'Parties', 'Pihak-pihak',
    'Key dates', 'Tarikh penting',
    'Position and strategy', 'Pendirian dan strategi',
    'Decisions and instructions', 'Keputusan dan arahan',
    'Open points', 'Perkara belum selesai',
    'What is worth knowing about this case from one chat to the next. The assistant reads these notes each time the case is brought into a chat, and adds to them as it learns about the case. Correct anything that is wrong: the assistant takes the notes as the firm’s record.', 'Apa yang patut diketahui tentang kes ini dari satu chat ke chat seterusnya. Pembantu membaca nota ini setiap kali kes dibawa masuk ke dalam chat, dan menambahnya apabila ia mengetahui lebih lanjut tentang kes. Betulkan apa-apa yang salah: pembantu menganggap nota ini sebagai rekod firma.',
    'What is worth knowing about this case from one chat to the next. The assistant reads these notes each time the case is brought into a chat. Correct anything that is wrong: the assistant takes the notes as the firm’s record.', 'Apa yang patut diketahui tentang kes ini dari satu chat ke chat seterusnya. Pembantu membaca nota ini setiap kali kes dibawa masuk ke dalam chat. Betulkan apa-apa yang salah: pembantu menganggap nota ini sebagai rekod firma.',
    'No notes yet. Start a chat with this case and the assistant notes its key points, or add a note yourself.', 'Belum ada nota. Mulakan chat dengan kes ini dan pembantu akan mencatat perkara pentingnya, atau tambah nota sendiri.',
    'No notes yet. Add the key points of this case, so every chat about it starts from them.', 'Belum ada nota. Tambah perkara penting kes ini, supaya setiap chat tentangnya bermula daripadanya.',
    'Written by', 'Ditulis oleh',
    'The assistant', 'Pembantu',
    'Change this note', 'Ubah nota ini',
    'Delete this note', 'Padam nota ini',
    'Delete this note?', 'Padam nota ini?',
    'The note was changed.', 'Nota telah diubah.',
    'The note was added.', 'Nota telah ditambah.',
    'The note could not be saved. Check the connection, then try again.', 'Nota tidak dapat disimpan. Semak sambungan, kemudian cuba lagi.',
    'The note could not be deleted. Check the connection, then try again.', 'Nota tidak dapat dipadam. Semak sambungan, kemudian cuba lagi.',
    'Write the note first.', 'Tulis nota dahulu.',
    'A note needs some text.', 'Nota memerlukan teks.',
    'Open the notes', 'Buka nota',
    'Undone. The notes are as they were before this answer.', 'Dibuat asal. Nota kembali seperti sebelum jawapan ini.',
    'Undo these notes?', 'Buat asal nota ini?',
    'The notes were undone.', 'Nota telah dibuat asal.',
    'Read in the firm’s law library', 'Dibaca dalam pustaka undang-undang firma',
    'What the assistant works from: the documents of each case, the text of the law, and the firm’s own way of drafting.', 'Bahan kerja pembantu: dokumen setiap kes, teks undang-undang, dan cara firma sendiri menderaf.',
    'Case folders', 'Folder kes',
    'Parts of the knowledge base', 'Bahagian pangkalan pengetahuan',
    'The law library could not be loaded. Check the connection, then open this tab again.', 'Pustaka undang-undang tidak dapat dimuatkan. Semak sambungan, kemudian buka tab ini semula.',
    'Loading the law library…', 'Memuatkan pustaka undang-undang…',
    'The law library is empty. Ask an admin to update it here.', 'Pustaka undang-undang kosong. Minta admin mengemas kininya di sini.',
    'New laws came with the last update', 'Undang-undang baharu tiba bersama kemas kini terakhir',
    'The laws are not in the library yet', 'Undang-undang belum dimasukkan ke dalam pustaka',
    'Update the library', 'Kemas kini pustaka',
    'Updating the library…', 'Mengemas kini pustaka…',
    'Type a law’s name to find it, or words to search the text', 'Taip nama undang-undang untuk mencarinya, atau perkataan untuk mencari dalam teks',
    'Find a law or search the text', 'Cari undang-undang atau cari dalam teks',
    'All places', 'Semua tempat',
    'Federal', 'Persekutuan',
    'Search the text', 'Cari dalam teks',
    'Show the list of laws', 'Tunjukkan senarai undang-undang',
    'Searching the library…', 'Mencari dalam pustaka…',
    'Nothing in the library matches these words. Try fewer words, or the words the law itself uses.', 'Tiada apa-apa dalam pustaka yang sepadan dengan perkataan ini. Cuba kurangkan perkataan, atau guna perkataan yang digunakan oleh undang-undang itu sendiri.',
    'Law', 'Undang-undang',
    'Place', 'Tempat',
    'Provisions', 'Peruntukan',
    'Text as at', 'Teks setakat',
    'No date given', 'Tiada tarikh diberi',
    'No law in the library has this name. Press Search the text to look for the words inside the laws.', 'Tiada undang-undang dalam pustaka dengan nama ini. Tekan Cari dalam teks untuk mencari perkataan itu di dalam undang-undang.',
    'The library could not be searched. Check the connection, then try again.', 'Carian dalam pustaka tidak dapat dibuat. Semak sambungan, kemudian cuba lagi.',
    'Opening the law…', 'Membuka undang-undang…',
    'The law could not be opened. Check the connection, then try again.', 'Undang-undang tidak dapat dibuka. Semak sambungan, kemudian cuba lagi.',
    'A copy for reference, not the Gazette text. Amendments made after the date above are not in it.', 'Salinan untuk rujukan, bukan teks Warta. Pindaan yang dibuat selepas tarikh di atas tiada di dalamnya.',
    'Search the text of this law', 'Cari dalam teks undang-undang ini',
    'Show all provisions', 'Tunjukkan semua peruntukan',
    'Searching this law…', 'Mencari dalam undang-undang ini…',
    'This provision could not be opened. The library may have been updated since the answer was written.', 'Peruntukan ini tidak dapat dibuka. Pustaka mungkin telah dikemas kini selepas jawapan ditulis.',
    'Open the whole law', 'Buka seluruh undang-undang',
    'The library could not be updated. Try again, or run “php artisan laws:import” on the server.', 'Pustaka tidak dapat dikemas kini. Cuba lagi, atau jalankan “php artisan laws:import” di pelayan.',
    'How this firm writes each kind of document: what to check first, the structure, the style and the mistakes to avoid. The assistant reads the guide before it drafts that kind of document. The guides that came with the application are a starting draft that no lawyer has checked: read each one, correct it to the firm’s practice and save it.', 'Cara firma ini menulis setiap jenis dokumen: apa yang perlu disemak dahulu, struktur, gaya dan kesilapan yang perlu dielakkan. Pembantu membaca panduan itu sebelum menderaf dokumen jenis tersebut. Panduan yang datang bersama aplikasi ialah deraf permulaan yang belum disemak oleh mana-mana peguam: baca setiap satu, betulkan mengikut amalan firma dan simpan.',
    'How this firm writes each kind of document: what to check first, the structure, the style and the mistakes to avoid. The assistant reads the guide before it drafts that kind of document. The guides that came with the application are a starting draft that no lawyer has checked; an admin can correct them to the firm’s practice.', 'Cara firma ini menulis setiap jenis dokumen: apa yang perlu disemak dahulu, struktur, gaya dan kesilapan yang perlu dielakkan. Pembantu membaca panduan itu sebelum menderaf dokumen jenis tersebut. Panduan yang datang bersama aplikasi ialah deraf permulaan yang belum disemak oleh mana-mana peguam; admin boleh membetulkannya mengikut amalan firma.',
    'Add guide', 'Tambah panduan',
    'The drafting guides could not be loaded. Check the connection, then open this tab again.', 'Panduan drafting tidak dapat dimuatkan. Semak sambungan, kemudian buka tab ini semula.',
    'Loading the drafting guides…', 'Memuatkan panduan drafting…',
    'No drafting guides yet.', 'Belum ada panduan drafting.',
    'No drafting guides yet. Add the first one: how the firm writes a letter of demand, for example.', 'Belum ada panduan drafting. Tambah yang pertama: contohnya, cara firma menulis surat tuntutan.',
    'Guide', 'Panduan',
    'Not checked yet', 'Belum disemak',
    'Not checked by the firm yet', 'Belum disemak oleh firma',
    'Not checked by the firm yet.', 'Belum disemak oleh firma.',
    'Add a drafting guide', 'Tambah panduan drafting',
    'Change this drafting guide', 'Ubah panduan drafting ini',
    'The assistant reads this guide before it drafts a document of this kind.', 'Pembantu membaca panduan ini sebelum menderaf dokumen jenis ini.',
    'Use it when', 'Gunakan apabila',
    'For example, Letter of undertaking', 'Contohnya, Surat aku janji',
    'For example, the client must give a written undertaking', 'Contohnya, klien perlu memberi aku janji bertulis',
    'Write what to check first, the structure, the firm’s style and the mistakes to avoid. Saving records the guide as checked by you.', 'Tulis apa yang perlu disemak dahulu, struktur, gaya firma dan kesilapan yang perlu dielakkan. Apabila disimpan, panduan ini direkodkan sebagai telah disemak oleh anda.',
    'Edit guide', 'Sunting panduan',
    'Save guide', 'Simpan panduan',
    'The guide could not be saved. Check the connection, then try again.', 'Panduan tidak dapat disimpan. Semak sambungan, kemudian cuba lagi.',
    'The guide could not be deleted. Check the connection, then try again.', 'Panduan tidak dapat dipadam. Semak sambungan, kemudian cuba lagi.',
    'The guide was saved, and is recorded as checked by you.', 'Panduan telah disimpan, dan direkodkan sebagai telah disemak oleh anda.',
    'The guide was added.', 'Panduan telah ditambah.',
    'The assistant no longer has this guide when it drafts. This cannot be undone.', 'Pembantu tidak lagi mempunyai panduan ini semasa menderaf. Tindakan ini tidak boleh dibuat asal.',
    'Give the guide a title.', 'Beri tajuk kepada panduan.',
    'Write the guide first.', 'Tulis panduan dahulu.',
  ];

  /* The same English word with another meaning in a table heading. */
  var TH_PAIRS = { 'About': 'Anggaran' };

  /* Left in place on purpose: the same in Malay, a name, or a figure. Used by the checks only. */
  var KEEP = ['ARM', 'A.R Majidi & Co', 'Chat', 'AI', 'Log', 'Model', 'Status', 'Admin', 'Import', 'Bahasa Malaysia', 'Johor', 'Kedah', 'Kelantan', 'Melaka',
    'Negeri Sembilan', 'Pahang', 'Perak', 'Perlis', 'Pulau Pinang', 'Sabah', 'Sarawak', 'Selangor', 'Terengganu', 'W.P. Kuala Lumpur', 'W.P. Labuan', 'W.P. Putrajaya',
    '(GMT+8) Kuala Lumpur', '(GMT+8) Kuching', 'RM 200', 'RM 500', 'RM 1,000'];

  /* ---------- Small helpers for the patterns ---------- */
  var MONTH = { jan: 'Jan', feb: 'Feb', mar: 'Mac', apr: 'Apr', may: 'Mei', jun: 'Jun', jul: 'Jul', aug: 'Ogo', sep: 'Sep', sept: 'Sep', oct: 'Okt', nov: 'Nov', dec: 'Dis' };
  var UNIT = { file: 'fail', question: 'soalan', folder: 'folder', step: 'langkah', month: 'bulan', day: 'hari', 'working day': 'hari bekerja', row: 'baris',
    page: 'muka surat', document: 'dokumen', answer: 'jawapan', bundle: 'ikatan', minute: 'minit', hour: 'jam', character: 'aksara', year: 'tahun', token: 'token',
    code: 'kod', attempt: 'percubaan' };
  var ROLE = { Admin: 'Admin', Partner: 'Rakan kongsi', Staff: 'Staf' };
  var LEVEL = { 'Subordinate Court': 'Mahkamah Rendah', 'High Court': 'Mahkamah Tinggi', 'Court of Appeal': 'Mahkamah Rayuan' };
  var DOCTYPE = { 'Court document': 'Dokumen mahkamah', 'Correspondence': 'Surat-menyurat', 'Contract': 'Kontrak', 'Evidence': 'Bukti' };
  var STARTER = { 'System': 'Sistem', 'The server': 'pelayan' };
  var SECTION = { General: 'Umum', Security: 'Keselamatan', AI: 'AI' };
  var PERSON_DID = { 'name': 'nama', 'email address': 'alamat e-mel', 'account turned on': 'akaun dihidupkan', 'account turned off': 'akaun dimatikan',
    'new password': 'kata laluan baharu', 'two-step verification turned off': 'pengesahan dua langkah dimatikan' };

  /* Pieces of regular expressions. */
  var DATE_ = '\\d{1,2} [A-Za-z]{3,4} \\d{4}|\\d{2}/\\d{2}/\\d{4}|\\d{4}-\\d{2}-\\d{2}';
  var DATE = '(' + DATE_ + ')';
  var DAYW = '(Today|Yesterday|' + DATE_ + ')';
  var TIME = '(\\d{1,2}:\\d{2}(?: [AP]M)?)';
  var SLA_ = '\\d+ months?(?: and \\d+ (?:working )?days?)?|\\d+ (?:working )?days?';
  var SIZE = '([\\d.,]+ (?:KB|MB|GB))';
  var UNITS_ = 'file|question|folder|step|month|working day|day|row|page|document|answer|bundle|minute|hour|character|year|token|code|attempt';

  /* "31 Dec 2026" to "31 Dis 2026". The other date formats are figures only and stay. */
  function date(s) {
    var m = /^(\d{1,2}) ([A-Za-z]{3,4}) (\d{4})$/.exec(s);
    return m && MONTH[m[2].toLowerCase()] ? m[1] + ' ' + MONTH[m[2].toLowerCase()] + ' ' + m[3] : s;
  }
  function day(s) {
    return s === 'Today' ? 'Hari ini' : s === 'Yesterday' ? 'Semalam' : s === 'today' ? 'hari ini' : s === 'yesterday' ? 'semalam' : date(s);
  }
  /* "1 month and 14 working days" to "1 bulan dan 14 hari bekerja". */
  function sla(s) {
    return s.replace(/(\d+) (months?|working days?|days?)/g, function (m, n, u) {
      return n + ' ' + (u.charAt(0) === 'm' ? 'bulan' : u.charAt(0) === 'w' ? 'hari bekerja' : 'hari');
    }).replace(' and ', ' dan ');
  }
  function mapList(text, sep, fn, join) {
    var parts = text.split(sep), out = [], i, v;
    for (i = 0; i < parts.length; i++) { v = fn(parts[i]); if (v == null) return null; out.push(v); }
    return out.join(join);
  }

  /* ---------- Patterns: strings with a number, a date or a name in them ----------
     opt.attr: attributes only. opt.id: only in the element with that id. opt.who, opt.log, opt.title: only there. */
  var PATTERNS = [];
  function add(re, fn, opt) {
    /* A pattern that opens with a free part can only stand for a whole string, never for one message among several. */
    PATTERNS.push({ re: new RegExp('^' + re + '$'), fn: fn, opt: opt || null, whole: /^\(\?:\(\.[+*]\)|^\(\.[+*]\)/.test(re) });
  }
  var ATTR = { attr: true }, LOG = { log: true }, TITLE = { title: true };

  /* Dates, days and amounts */
  add('(\\d{1,2}) ([A-Za-z]{3,4}) (\\d{4})', function (m) { return date(m[0]); });
  add(DAYW + ', ' + TIME, function (m) { return day(m[1]) + ', ' + m[2]; });
  add('Final, (today|yesterday|' + DATE_ + ')', function (m) { return 'Muktamad, ' + day(m[1]); });
  add('([\\d,]+) (' + UNITS_ + ')s?', function (m) { return m[1] + ' ' + UNIT[m[2]]; });
  add('(' + SLA_ + ')', function (m) { return sla(m[1]); });
  add('([\\d,]+ (?:tokens|minutes)) \\(set on the server\\)', function (m) { return tr(m[1]) + ' (ditetapkan pada pelayan)'; });
  add('Version ([\\d.]+)', function (m) { return 'Versi ' + m[1]; });

  /* What the assistant changed in a workflow: "Added the step “X” to the stage “Y”: linked “a.pdf”, marked done on 3 Dec 2026".
     Names in “ ” are the firm's own words and stay as they are; only what stands between them is translated. */
  var WF_WORDS = [
    [/marked done on (\d{1,2} [A-Za-z]{3,4} \d{4})/g, function (m, d) { return 'ditanda selesai pada ' + date(d); }],
    [/ with the outcome /g, ' dengan keputusan '],
    [/renamed to /g, 'dinamakan semula kepada '],
    [/guidance rewritten/g, 'panduan ditulis semula'],
    [/no longer optional/g, 'tidak lagi pilihan'],
    [/\boptional\b/g, 'pilihan'],
    [/no document needed/g, 'tiada dokumen diperlukan'],
    [/needs a document/g, 'memerlukan dokumen'],
    [/file unlinked/g, 'pautan fail dibuang'],
    [/\blinked /g, 'dipautkan '],
    [/\bmoved\b/g, 'dipindahkan'],
    [/now in the stage /g, 'kini dalam peringkat '],
    [/taken out of its stage/g, 'dikeluarkan daripada peringkatnya'],
    [/open again/g, 'dibuka semula'],
    [/marked not needed/g, 'ditanda tidak perlu'],
    [/time limit: no time limit/g, 'tiada had masa'],
    [/time limit: appeal deadline, counted from the judgment/g, 'had masa: tarikh akhir rayuan, dikira dari penghakiman'],
    [/time limit: /g, 'had masa: '],
    [/(\d+) (months?|working days?|days?)/g, function (m, n, u) { return n + ' ' + (u.charAt(0) === 'm' ? 'bulan' : u.charAt(0) === 'w' ? 'hari bekerja' : 'hari'); }],
    [/ and (?=\d)/g, ' dan '],
    [/ from (\d{1,2} [A-Za-z]{3,4} \d{4})/g, function (m, d) { return ' dari ' + date(d); }],
    [/ after step (\d+) is done/g, ' selepas langkah $1 selesai']
  ];
  function wfNotes(s) {
    return s.split(/(“[^”]*”)/).map(function (part, i) {
      if (i % 2) return part;
      for (var k = 0; k < WF_WORDS.length; k++) part = part.replace(WF_WORDS[k][0], WF_WORDS[k][1]);
      return part;
    }).join('');
  }
  function wfLine(s) {
    var m = /^Added the step (“.+?”)(?: to the stage (“.+?”))?(?:: (.+))?$/.exec(s);
    if (m) return 'Menambah langkah ' + m[1] + (m[2] ? ' ke peringkat ' + m[2] : '') + (m[3] ? ': ' + wfNotes(m[3]) : '');
    m = /^Changed the step (“.+?”): (.+)$/.exec(s);
    if (m) return 'Mengubah langkah ' + m[1] + ': ' + wfNotes(m[2]);
    m = /^Deleted the step (“.+”)$/.exec(s);
    return m ? 'Memadam langkah ' + m[1] : null;
  }
  add('“(.+\\.doc)” was downloaded with the names of this case filled in\\.( Fill in the blanks left in square brackets\\.)?( Then attach the signed copy to mark the step done\\.)?', function (m) {
    return '“' + m[1] + '” telah dimuat turun dengan nama kes ini sudah terisi.' + (m[2] ? ' Isi ruang kosong dalam kurungan siku.' : '') + (m[3] ? ' Kemudian lampirkan salinan bertandatangan untuk menandakan langkah selesai.' : '');
  });
  /* One line of what the assistant took out of a case folder. */
  function folderLine(s) {
    var m = /^Removed (“.+”) \((.+?)\), identical to (“.+”), which stays$/.exec(s);
    if (m) return 'Membuang ' + m[1] + ' (' + m[2] + '), sama dengan ' + m[3] + ', yang kekal';
    m = /^Removed (“.+”) \((.+?)\), at the lawyer’s request$/.exec(s);
    return m ? 'Membuang ' + m[1] + ' (' + m[2] + '), atas permintaan peguam' : null;
  }
  /* One line of what the assistant put in a case folder. */
  function filedLine(s) {
    var m = /^Put (“.+?”) in the case folder(?:, renamed from (“.+”))?$/.exec(s);
    return m ? 'Memasukkan ' + m[1] + ' ke folder kes' + (m[2] ? ', dinamakan semula daripada ' + m[2] : '') : null;
  }
  add('(Put “.+)', function (m) { return filedLine(m[1]); });
  add('Cases: (Put “.+)', function (m) { var v = filedLine(m[1]); return v ? 'Kes: ' + v : null; });
  add('Put in the case folder: (.+)', function (m) { return 'Dimasukkan ke folder kes: ' + m[1]; });
  add('Filing undone: (.+)', function (m) { return 'Pemfailan dibuat asal: ' + m[1]; });
  add('(\\d+) documents? that this answer put in the folder of “(.+)” (?:leaves|leave) it again\\. (?:It stays|They stay) in this chat\\.', function (m) {
    return m[1] + ' dokumen yang dimasukkan oleh jawapan ini ke folder “' + m[2] + '” dikeluarkan semula. Ia kekal dalam chat ini.';
  });
  add('(Removed “.+)', function (m) { return folderLine(m[1]); });
  add('Case folder: (.+)', function (m) { var v = folderLine(m[1]); return v ? 'Folder kes: ' + v : null; });
  add('Files removed: (.+)', function (m) { return 'Fail dibuang: ' + m[1]; });
  add('Files put back: (.+)', function (m) { return 'Fail dimasukkan semula: ' + m[1]; });
  add('(\\d+) files? that this answer removed (?:goes|go) back into the folder of “(.+)”\\.', function (m) {
    return m[1] + ' fail yang dibuang oleh jawapan ini dimasukkan semula ke folder “' + m[2] + '”.';
  });
  add('The files removed from “(.+)” are no longer kept, so they cannot be put back\\. Upload them to the case folder again\\.', function (m) {
    return 'Fail yang dibuang daripada “' + m[1] + '” tidak lagi disimpan, jadi tidak boleh dimasukkan semula. Muat naik semula ke folder kes.';
  });
  /* One line of what the assistant did when it registered a case. */
  function caseLine(s) {
    var m = /^Registered the case (“.+”)(?: for (.+))?$/.exec(s);
    if (m) return 'Mendaftar kes ' + m[1] + (m[2] ? ' untuk ' + m[2] : '');
    m = /^Workflow: (.+), (\d+) steps?, counted from (.+)$/.exec(s);
    if (m) return 'Aliran kerja: ' + m[1] + ', ' + m[2] + ' langkah, dikira dari ' + m[3];
    m = /^Put in the case folder: (.+)$/.exec(s);
    if (m) return 'Dimasukkan ke folder kes: ' + m[1];
    m = /^(?:Court: (.+?))?(?:, )?(?:Case number: (.+))?$/.exec(s);
    if (m && (m[1] || m[2])) return [m[1] ? 'Mahkamah: ' + m[1] : '', m[2] ? 'No. kes: ' + m[2] : ''].filter(Boolean).join(', ');
    return s === 'No workflow yet' ? 'Belum ada aliran kerja' : null;
  }
  add('(Registered the case “.+|Workflow: .+, \\d+ steps?, counted from .+|Put in the case folder: .+|Court: .+|Case number: .+)', function (m) { return caseLine(m[1]); });
  add('Cases: (.+)', function (m) { var v = caseLine(m[1]); return v ? 'Kes: ' + v : null; });
  add('Case registered: (.+)', function (m) { return 'Kes didaftarkan: ' + m[1]; });
  add('Registration undone: (.+)', function (m) { return 'Pendaftaran dibuat asal: ' + m[1]; });
  add('“(.+)” is taken out of the register, with its workflow, bundles and notes\\. The documents stay in this chat\\.', function (m) {
    return '“' + m[1] + '” dikeluarkan daripada daftar, bersama aliran kerja, ikatan dan notanya. Dokumen kekal dalam chat ini.';
  });
  add('Documents have been added to the folder of “(.+)” since this answer, so the registration cannot be undone here\\. Delete the case on the Case screen instead\\.', function (m) {
    return 'Dokumen telah ditambah ke folder “' + m[1] + '” sejak jawapan ini, jadi pendaftaran tidak boleh dibuat asal di sini. Padam kes di skrin Kes.';
  });
  /* One line of what the assistant changed in a case's bundles. */
  function bundleLine(s) {
    var m = /^Added the bundle (“.+”) with (\d+) documents?$/.exec(s);
    if (m) return 'Menambah ikatan ' + m[1] + ' dengan ' + m[2] + ' dokumen';
    m = /^Changed the bundle (“.+”): (.+)$/.exec(s);
    if (m) return 'Mengubah ikatan ' + m[1] + ': ' + m[2].replace('cover details', 'butiran muka depan').replace(' and ', ' dan ').replace(/documents \((\d+)\)/, 'dokumen ($1)');
    m = /^Deleted the bundle (“.+”)$/.exec(s);
    return m ? 'Memadam ikatan ' + m[1] : null;
  }
  add('((?:Added|Changed|Deleted) the bundle “.+)', function (m) { return bundleLine(m[1]); });
  add('Bundles: (.+)', function (m) { var v = bundleLine(m[1]); return v ? 'Ikatan: ' + v : null; });
  add('Bundles changed: (.+)', function (m) { return 'Ikatan diubah: ' + m[1]; });
  add('Bundle changes undone: (.+)', function (m) { return 'Perubahan ikatan dibuat asal: ' + m[1]; });
  add('The bundles of “(.+)” go back to how they were before this answer\\. The documents stay in the case folder\\.', function (m) {
    return 'Ikatan bagi “' + m[1] + '” kembali seperti sebelum jawapan ini. Dokumen kekal dalam folder kes.';
  });
  add('The bundles of “(.+)” have been changed since this answer, so the answer’s changes cannot be undone in one go\\. Change the bundles on the Case screen instead\\.', function (m) {
    return 'Ikatan bagi “' + m[1] + '” telah diubah selepas jawapan ini, jadi perubahan jawapan ini tidak boleh dibuat asal sekali gus. Ubah ikatan di skrin Kes.';
  });
  /* One line of what the assistant changed in the firm's templates. */
  var TPL_WORDS = [[/\bdescription\b/g, 'keterangan'], [/type of matter/g, 'jenis perkara'], [/\bside\b/g, 'pihak'], [/\brole\b/g, 'peranan'], [/\bname\b/g, 'nama'],
    [/made not active/g, 'dinyahaktifkan'], [/made active/g, 'diaktifkan'], [/all steps replaced/g, 'semua langkah diganti'], [/\((\d+) steps?\)/g, '($1 langkah)']];
  function tplLine(s) {
    var m = /^Added the template (“.+”) with (\d+) steps?$/.exec(s);
    if (m) return 'Menambah templat ' + m[1] + ' dengan ' + m[2] + ' langkah';
    m = /^Changed the template (“.+?”): (.+)$/.exec(s);
    if (m) { var what = m[2]; for (var k = 0; k < TPL_WORDS.length; k++) what = what.replace(TPL_WORDS[k][0], TPL_WORDS[k][1]); return 'Mengubah templat ' + m[1] + ': ' + what; }
    m = /^Deleted the template (“.+”)$/.exec(s);
    if (m) return 'Memadam templat ' + m[1];
    m = /^Template (“.+?”): added the step (“.+?”)(?: to the stage (“.+”))?$/.exec(s);
    if (m) return 'Templat ' + m[1] + ': menambah langkah ' + m[2] + (m[3] ? ' ke peringkat ' + m[3] : '');
    m = /^Template (“.+?”): changed the step (“.+?”)( and moved it)?$/.exec(s);
    if (m) return 'Templat ' + m[1] + ': mengubah langkah ' + m[2] + (m[3] ? ' dan memindahkannya' : '');
    m = /^Template (“.+?”): deleted the step (“.+”)$/.exec(s);
    return m ? 'Templat ' + m[1] + ': memadam langkah ' + m[2] : null;
  }
  add('((?:Added|Changed|Deleted) the template “.+|Template “.+”: (?:added|changed|deleted) the step “.+)', function (m) { return tplLine(m[1]); });
  add('Templates: (.+)', function (m) { var v = tplLine(m[1]); return v ? 'Templat: ' + v : null; });
  add('((?:Added|Changed|Deleted) the step “.+)', function (m) { return wfLine(m[1]); });
  add('Workflow: ((?:Added|Changed|Deleted) the step “.+)', function (m) { var v = wfLine(m[1]); return v ? 'Aliran kerja: ' + v : null; });
  add('Workflow changed: (.+)', function (m) { return 'Aliran kerja diubah: ' + m[1]; });
  add('Workflow changes undone: (.+)', function (m) { return 'Perubahan aliran kerja dibuat asal: ' + m[1]; });
  add('The workflow of “(.+)” goes back to how it was before this answer\\. Nothing else about the case changes\\.', function (m) {
    return 'Aliran kerja “' + m[1] + '” kembali seperti sebelum jawapan ini. Perkara lain tentang kes tidak berubah.';
  });
  add('The workflow of “(.+)” has been changed since this answer, so the answer’s changes cannot be undone in one go\\. Change the steps on the Case screen instead\\.', function (m) {
    return 'Aliran kerja “' + m[1] + '” telah diubah selepas jawapan ini, jadi perubahan jawapan ini tidak boleh dibuat asal sekali gus. Ubah langkah di skrin Kes.';
  });
  /* The case bank */
  add('Searching the case bank for (“.+)', function (m) { return 'Mencari dalam bank kes: ' + m[1]; });
  add('Saved to the case bank, not checked: (.+)', function (m) { return 'Disimpan dalam bank kes, belum disemak: ' + m[1]; });
  add('Added by (.+) and not checked yet(\\.?)', function (m) { return 'Ditambah oleh ' + m[1] + ' dan belum disemak' + m[2]; });
  add('Checked by ([^,]+)', function (m) { return 'Disemak oleh ' + m[1]; });
  add('Not checked \\((\\d+)\\)', function (m) { return 'Belum disemak (' + m[1] + ')'; });
  add('Change or check (.+)', function (m) { return 'Ubah atau semak ' + m[1]; });
  add('This case is already in the case bank: (.+)\\.', function (m) { return 'Kes ini sudah ada dalam bank kes: ' + m[1] + '.'; });
  add('The case bank keeps up to ([\\d,]+) cases\\. Delete some first\\.', function (m) { return 'Bank kes menyimpan sehingga ' + m[1] + ' kes. Padam beberapa dahulu.'; });
  /* Memories: case notes, the law library, the drafting guides */
  var TOPIC_MS = { 'Facts': 'Fakta', 'Parties': 'Pihak-pihak', 'Key dates': 'Tarikh penting', 'Position and strategy': 'Pendirian dan strategi', 'Decisions and instructions': 'Keputusan dan arahan', 'Open points': 'Perkara belum selesai' };
  function noteLine(s) {
    var m = /^Noted under (.+?): (“.+)$/.exec(s);
    if (m) return 'Dicatat di bawah ' + (TOPIC_MS[m[1]] || m[1]) + ': ' + m[2];
    m = /^Changed the note under (.+?): (“.+)$/.exec(s);
    if (m) return 'Mengubah nota di bawah ' + (TOPIC_MS[m[1]] || m[1]) + ': ' + m[2];
    m = /^Deleted the note under (.+?): (“.+)$/.exec(s);
    return m ? 'Memadam nota di bawah ' + (TOPIC_MS[m[1]] || m[1]) + ': ' + m[2] : null;
  }
  add('((?:Noted under|Changed the note under|Deleted the note under) .+)', function (m) { return noteLine(m[1]); });
  add('Case notes: (.+)', function (m) { return 'Nota kes: ' + (noteLine(m[1]) || m[1]); });
  add('Case notes saved: (.+)', function (m) { return 'Nota kes disimpan: ' + m[1]; });
  add('Case notes undone: (.+)', function (m) { return 'Nota kes dibuat asal: ' + m[1]; });
  add('Notes \\((\\d+)\\)', function (m) { return 'Nota (' + m[1] + ')'; });
  add('The notes of “(.+)” go back to how they were before this answer\\. Nothing else about the case changes\\.', function (m) {
    return 'Nota “' + m[1] + '” kembali seperti sebelum jawapan ini. Perkara lain tentang kes tidak berubah.';
  });
  add('The notes of “(.+)” have been changed since this answer, so the answer’s notes cannot be undone in one go\\. Change the notes on the Case screen instead\\.', function (m) {
    return 'Nota “' + m[1] + '” telah diubah selepas jawapan ini, jadi nota jawapan ini tidak boleh dibuat asal sekali gus. Ubah nota di skrin Kes.';
  });
  add('The note is removed from “(.+)”, and the assistant no longer reads it\\. This cannot be undone\\.', function (m) {
    return 'Nota ini dibuang daripada “' + m[1] + '”, dan pembantu tidak lagi membacanya. Tindakan ini tidak boleh dibuat asal.';
  });
  add('A note takes up to (\\d+) characters\\. Keep it to the point, or split it into two notes\\.', function (m) { return 'Satu nota memuatkan sehingga ' + m[1] + ' aksara. Ringkaskan, atau pecahkan kepada dua nota.'; });
  add('The case already has this note, with id (\\d+)\\.', function (m) { return 'Kes ini sudah mempunyai nota ini, dengan id ' + m[1] + '.'; });
  add('Searching (the law library|the .+?) for “(.+)”', function (m) { return 'Mencari dalam ' + (m[1] === 'the law library' ? 'pustaka undang-undang' : m[1].replace(/^the /, '')) + ': “' + m[2] + '”'; });
  add('Reading the (.+)', function (m) { return /^firm’s guide: /.test(m[1]) ? 'Membaca panduan firma: ' + m[1].replace(/^firm’s guide: /, '') : 'Membaca ' + m[1]; });
  add('Opening “(.+)”', function (m) { return 'Membuka “' + m[1] + '”'; });
  add('Described (\\d+) documents? for later chats', function (m) { return 'Menerangkan ' + m[1] + ' dokumen untuk chat akan datang'; });
  add('The text of (\\d+) laws? kept on the firm’s server: Federal Acts, the laws of Sabah and the laws of Sarawak\\. The assistant reads a provision here before it says what the provision provides\\. Each text is current to the date shown beside it, so check for later amendments before you rely on it\\.', function (m) {
    return 'Teks ' + m[1] + ' undang-undang yang disimpan di pelayan firma: Akta Persekutuan, undang-undang Sabah dan undang-undang Sarawak. Pembantu membaca peruntukan di sini sebelum menyatakan apa yang diperuntukkan. Setiap teks adalah setakat tarikh yang ditunjukkan di sebelahnya, jadi semak pindaan kemudian sebelum anda bergantung padanya.';
  });
  add('(\\d+) laws? came with the application and (\\d+) are in the library\\. Putting them in takes a minute or two\\.', function (m) {
    return m[1] + ' undang-undang datang bersama aplikasi dan ' + m[2] + ' sudah ada dalam pustaka. Memasukkannya mengambil masa satu atau dua minit.';
  });
  add('The law library now holds (\\d+) laws?\\.', function (m) { return 'Pustaka undang-undang kini mengandungi ' + m[1] + ' undang-undang.'; });
  add('Copied from (.+)', function (m) { return 'Disalin daripada ' + m[1]; });
  add('Text as at (.+?)\\. A copy for reference from (.+)\\. Check for later amendments before you rely on it\\.', function (m) {
    return 'Teks setakat ' + m[1] + '. Salinan untuk rujukan daripada ' + m[2] + '. Semak pindaan kemudian sebelum anda bergantung padanya.';
  });
  add('The source gives no date for this text\\. A copy for reference from (.+)\\. Check for later amendments before you rely on it\\.', function (m) {
    return 'Sumber tidak memberi tarikh bagi teks ini. Salinan untuk rujukan daripada ' + m[1] + '. Semak pindaan kemudian sebelum anda bergantung padanya.';
  });
  add('Checked by (.+), (.+?)(\\.?)', function (m) { return 'Disemak oleh ' + m[1] + ', ' + m[2] + m[3]; });
  add('A guide takes up to ([\\d,]+) characters\\. Shorten it, or split it into two guides\\.', function (m) { return 'Satu panduan memuatkan sehingga ' + m[1] + ' aksara. Pendekkan, atau pecahkan kepada dua panduan.'; });
  add('The firm keeps up to (\\d+) drafting guides\\. Delete one first\\.', function (m) { return 'Firma menyimpan sehingga ' + m[1] + ' panduan drafting. Padam satu dahulu.'; });
  add('(Claude [\\w .\\-]+?) \\((most thorough|faster, lower cost|fastest)\\)', function (m) {
    return m[1] + ' (' + { 'most thorough': 'paling teliti', 'faster, lower cost': 'lebih pantas, kos lebih rendah', 'fastest': 'paling pantas' }[m[2]] + ')';
  });
  add('For example, (.+)', function (m) { return 'Contohnya, ' + m[1]; }, ATTR);

  /* Page titles */
  add('(.+): Malaysian law assistant', function (m) { return m[1] + ': Pembantu undang-undang Malaysia'; }, TITLE);
  add('Sign in: (.+)', function (m) { return 'Log masuk: ' + m[1]; }, TITLE);
  add('Enter your code: (.+)', function (m) { return 'Masukkan kod anda: ' + m[1]; }, TITLE);

  /* Chat */
  add('(.+) assistant', function (m) { return 'Pembantu ' + m[1]; }, { who: true });
  add('(\\d+) questions?, earlier part archived', function (m) { return m[1] + ' soalan, bahagian awal diarkibkan'; });
  add('(\\d+) questions?, archived ' + DATE + '\\. Kept for reference\\.', function (m) { return m[1] + ' soalan, diarkibkan pada ' + date(m[2]) + '. Disimpan untuk rujukan.'; });
  add('Archived part (\\d+)', function (m) { return 'Bahagian arkib ' + m[1]; });
  add('End of archived part (\\d+)\\.', function (m) { return 'Tamat bahagian arkib ' + m[1] + '.'; });
  add('Files \\((\\d+)\\)', function (m) { return 'Fail (' + m[1] + ')'; });
  add('Tokens used: ([\\d,]+) read(?: \\(([\\d,]+) of them reused from earlier in this chat, at a lower price\\))?, ([\\d,]+) written\\.(?: Cost: about US\\$([\\d.,]+)(?: \\(RM ([\\d.,]+)\\))?\\.)?', function (m) {
    return 'Token digunakan: ' + m[1] + ' dibaca' + (m[2] ? ' (' + m[2] + ' daripadanya diguna semula daripada bahagian awal chat ini, pada harga lebih rendah)' : '') +
      ', ' + m[3] + ' ditulis.' + (m[4] ? ' Kos: kira-kira US$' + m[4] + (m[5] ? ' (RM ' + m[5] + ')' : '') + '.' : '');
  });
  add('Sending the question and (\\d+) files? to the assistant', function (m) { return 'Menghantar soalan dan ' + m[1] + ' fail kepada pembantu'; });
  add('The server could not take the question \\(error (\\d+)\\)\\. Ask again in a moment\\.', function (m) { return 'Pelayan tidak dapat menerima soalan (ralat ' + m[1] + '). Tanya semula sebentar lagi.'; });
  add('Source (\\d+)', function (m) { return 'Sumber ' + m[1]; }, ATTR);
  add('No past chat matches “([^”]*)”\\. Try a word from the question you asked\\.', function (m) { return 'Tiada chat lama yang sepadan dengan “' + m[1] + '”. Cuba satu perkataan daripada soalan yang anda tanya.'; });

  /* Attaching files */
  add('Uploading “([^”]+)” to the case folder…', function (m) { return 'Memuat naik “' + m[1] + '” ke folder kes…'; });
  add('Uploading (.+)…', function (m) { return 'Memuat naik ' + m[1] + '…'; });
  add('(.+), (\\d+) of (\\d+) files?', function (m) { return m[1] + ', ' + m[2] + ' daripada ' + m[3] + ' fail'; });
  add('(.+), (\\d+) files?', function (m) { return m[1] + ', ' + m[2] + ' fail'; });
  add('“([^”]+)” is already attached\\.', function (m) { return '“' + m[1] + '” sudah dilampirkan.'; });
  add('Not added: (“[^”]+”(?:, “[^”]+”)*)\\.', function (m) { return 'Tidak ditambah: ' + m[1] + '.'; });
  add('A PDF can be up to (\\d+) MB, other files up to (\\d+) MB\\.', function (m) { return 'PDF boleh sehingga ' + m[1] + ' MB, fail lain sehingga ' + m[2] + ' MB.'; });
  add('A question takes up to (\\d+) files, so the rest were left out\\.', function (m) { return 'Satu soalan menerima sehingga ' + m[1] + ' fail, jadi selebihnya ditinggalkan.'; });
  add('A question takes up to (\\d+) files\\. Remove some, then ask again\\.', function (m) { return 'Satu soalan menerima sehingga ' + m[1] + ' fail. Buang sebahagian, kemudian tanya semula.'; });
  add('“([^”]+)” was not added\\. It is larger than the server accepts\\.', function (m) { return '“' + m[1] + '” tidak ditambah. Saiznya lebih besar daripada yang diterima pelayan.'; });
  add('“([^”]+)” was not added: the server had a problem \\(error (\\d+)\\)\\. Try again\\.', function (m) { return '“' + m[1] + '” tidak ditambah: pelayan menghadapi masalah (ralat ' + m[2] + '). Cuba lagi.'; });
  add('“([^”]+)” was not added: the server could not be reached\\. Check the connection, then try again\\.', function (m) { return '“' + m[1] + '” tidak ditambah: pelayan tidak dapat dihubungi. Semak sambungan, kemudian cuba lagi.'; });
  add('“([^”]+)” was not added: it (.+)', function (m) { var why = reason(m[2]); return why ? '“' + m[1] + '” tidak ditambah: fail ini ' + why : null; });
  add('“([^”]+)” was not added\\.', function (m) { return '“' + m[1] + '” tidak ditambah.'; });
  add('PDF, Word, Excel, PowerPoint, CSV, text, PNG or JPG\\. Up to (\\d+) files a question\\. A PDF can be up to (\\d+) MB, other files up to (\\d+) MB\\. You can also paste a picture or drop files onto the box\\. A case folder brings every document in it\\.', function (m) {
    return 'PDF, Word, Excel, PowerPoint, CSV, teks, PNG atau JPG. Sehingga ' + m[1] + ' fail bagi satu soalan. PDF boleh sehingga ' + m[2] + ' MB, fail lain sehingga ' + m[3] +
      ' MB. Anda juga boleh menampal gambar atau melepaskan fail ke atas kotak. Folder kes membawa setiap dokumen di dalamnya.';
  });
  add('These case folders hold (\\d+) files, and one question takes up to (\\d+)\\. Import fewer folders, or attach only the files this question needs\\.', function (m) {
    return 'Folder kes ini mengandungi ' + m[1] + ' fail, dan satu soalan menerima sehingga ' + m[2] + '. Import lebih sedikit folder, atau lampirkan hanya fail yang diperlukan untuk soalan ini.';
  });
  add('The files in this chat would add up to more than (\\d+) MB, which is the most that can be read together\\. Remove a file, or start a new chat for it\\.', function (m) {
    return 'Jumlah fail dalam chat ini akan melebihi ' + m[1] + ' MB, iaitu had maksimum yang boleh dibaca bersama. Buang satu fail, atau mulakan chat baharu untuknya.';
  });
  add('The PDFs in this chat would add up to more than ([\\d,]+) pages, which is the most Claude reads at once\\. Attach only the PDFs this question needs, or start a new chat\\.', function (m) {
    return 'Jumlah PDF dalam chat ini akan melebihi ' + m[1] + ' muka surat, iaitu had maksimum yang dibaca Claude sekali gus. Lampirkan hanya PDF yang diperlukan untuk soalan ini, atau mulakan chat baharu.';
  });
  add('The firm has reached this month[’\']s spending limit of RM ([\\d,]+) for the assistant\\. An admin can raise it in Settings, on the AI tab\\. It starts again on the first of next month\\.', function (m) {
    return 'Firma telah mencapai had perbelanjaan bulan ini sebanyak RM ' + m[1] + ' untuk pembantu. Admin boleh menaikkannya di Tetapan, pada tab AI. Had bermula semula pada hari pertama bulan depan.';
  });

  /* Names of things in titles and screen-reader labels */
  add('Delete the step “([^”]+)”\\?', function (m) { return 'Padam langkah “' + m[1] + '”?'; });
  add('Delete “([^”]+)”\\?', function (m) { return 'Padam “' + m[1] + '”?'; });
  add('Turn off two-step verification for (.+)\\?', function (m) { return 'Matikan pengesahan dua langkah untuk ' + m[1] + '?'; });
  add('Turn off the account of (.+)\\?', function (m) { return 'Matikan akaun ' + m[1] + '?'; });
  add('Turn off two-step verification for (.+)', function (m) { return 'Matikan pengesahan dua langkah untuk ' + m[1]; }, ATTR);
  add('Turn (on|off) the account of (.+)', function (m) { return (m[1] === 'on' ? 'Hidupkan' : 'Matikan') + ' akaun ' + m[2]; }, ATTR);
  add('(Description of|Date of|Part for|Pages in) document (\\d+)', function (m) {
    return { 'Description of': 'Keterangan', 'Date of': 'Tarikh', 'Part for': 'Bahagian untuk', 'Pages in': 'Muka surat dalam' }[m[1]] + ' dokumen ' + m[2];
  }, ATTR);
  add('Document (\\d+) checked', function (m) { return 'Dokumen ' + m[1] + ' disemak'; }, ATTR);
  add('Outcome (\\d+)', function (m) { return 'Hasil ' + m[1]; }, ATTR);
  add('(\\d+) of (\\d+) steps done', function (m) { return m[1] + ' daripada ' + m[2] + ' langkah selesai'; });
  add('(\\d+) of (\\d+) steps', function (m) { return m[1] + ' daripada ' + m[2] + ' langkah'; });
  add('(\\d+) percent of the disk is used by the firm[’\']s files', function (m) { return m[1] + ' peratus cakera digunakan oleh fail firma'; }, ATTR);
  add('Open (.+)', function (m) { return 'Buka ' + m[1]; }, ATTR);
  add('Delete (.+)', function (m) { return 'Padam ' + m[1]; }, ATTR);
  add('Remove (.+)', function (m) { return 'Buang ' + m[1]; }, ATTR);
  add('Edit (.+)', function (m) { return 'Edit ' + m[1]; }, ATTR);
  add('Duplicate (.+)', function (m) { return 'Buat salinan ' + m[1]; }, ATTR);
  add('Change (.+)', function (m) { return 'Ubah ' + m[1]; }, ATTR);
  add('Change (.+)', function (m) { return 'Ubah ' + m[1]; }, { id: 'person-title' });

  /* My knowledge base and deleting */
  add('The file is removed from the folder of “([^”]+)”\\. A chat that already used it keeps its copy\\. This cannot be undone\\.', function (m) {
    return 'Fail dibuang daripada folder “' + m[1] + '”. Chat yang telah menggunakannya mengekalkan salinannya. Tindakan ini tidak boleh dibuat asal.';
  });
  add('“([^”]+)” could not be deleted\\. Check the connection, then try again\\.', function (m) { return '“' + m[1] + '” tidak dapat dipadam. Semak sambungan, kemudian cuba lagi.'; });
  add('Save (\\d+) files? to a case folder', function (m) { return 'Simpan ' + m[1] + ' fail ke folder kes'; });
  add('The answer in “(.+)” is ready\\.', function (m) { return 'Jawapan dalam “' + m[1] + '” sudah siap.'; });
  add('The question in “(.+)” was not answered\\.', function (m) { return 'Soalan dalam “' + m[1] + '” tidak dijawab.'; });
  add('A question waiting in “(.+)” was not sent\\. Open the chat to see why\\.', function (m) { return 'Soalan yang menunggu dalam “' + m[1] + '” tidak dihantar. Buka chat untuk melihat sebabnya.'; });
  add('(\\d+) folders?, (\\d+) files? selected', function (m) { return m[1] + ' folder, ' + m[2] + ' fail dipilih'; });
  add('(\\d+) of (\\d+)', function (m) { return m[1] + ' daripada ' + m[2]; });
  add('This also deletes (.+)\\. This cannot be undone\\.', function (m) {
    var parts = m[1].split(/, | and /), out = [], i, p, x;
    for (i = 0; i < parts.length; i++) {
      p = parts[i];
      if (p === 'its workflow') out.push('aliran kerjanya');
      else if ((x = /^(\d+) bundles?$/.exec(p))) out.push(x[1] + ' ikatan');
      else if ((x = /^the (\d+) files? in its case folder$/.exec(p))) out.push(x[1] + ' fail dalam folder kesnya');
      else return null;
    }
    return 'Tindakan ini turut memadam ' + (out.length > 1 ? out.slice(0, -1).join(', ') + ' dan ' + out[out.length - 1] : out[0]) + '. Tindakan ini tidak boleh dibuat asal.';
  });
  add('Your last change to “([^”]+)” is not saved yet\\. Check the connection\\. It will be tried again\\.', function (m) {
    return 'Perubahan terakhir anda pada “' + m[1] + '” belum disimpan. Semak sambungan. Ia akan dicuba semula.';
  });
  add('The (workflow templates|working days) could not be saved\\. Check the connection, then save again\\.', function (m) {
    return (m[1] === 'working days' ? 'Hari bekerja' : 'Templat aliran kerja') + ' tidak dapat disimpan. Semak sambungan, kemudian simpan semula.';
  });

  /* Cases and workflows */
  add('Open case folder \\((\\d+) files?\\)', function (m) { return 'Buka folder kes (' + m[1] + ' fail)'; });
  add('People on this case \\((\\d+)\\)', function (m) { return 'Pengguna dalam kes ini (' + m[1] + ')'; });
  add('People on “([^”]+)”', function (m) { return 'Pengguna dalam “' + m[1] + '”'; });
  add('Bundles \\((\\d+)\\)', function (m) { return 'Ikatan (' + m[1] + ')'; });
  add('Documents \\((\\d+)\\)', function (m) { return 'Dokumen (' + m[1] + ')'; });
  add('Steps \\((\\d+)\\)', function (m) { return 'Langkah (' + m[1] + ')'; });
  add('Due ' + DATE, function (m) { return 'Tarikh akhir ' + date(m[1]); });
  add('Done ' + DATE, function (m) { return 'Selesai ' + date(m[1]); });
  add('(' + SLA_ + ') after “([^”]+)”', function (m) { return sla(m[1]) + ' selepas “' + m[2] + '”'; });
  add('after “([^”]+)”', function (m) { return 'selepas “' + m[1] + '”'; });
  add('Next: (.+)\\. (No deadline|Due (?:' + DATE_ + ')|(?:' + SLA_ + ') after “[^”]+”)\\.', function (m) { return 'Seterusnya: ' + m[1] + '. ' + tr(m[2]) + '.'; });
  add('Attach: (.+?)(?: \\((Court document|Correspondence|Contract|Evidence)\\))?', function (m) { return 'Lampirkan: ' + m[1] + (m[2] ? ' (' + DOCTYPE[m[2]] + ')' : ''); });
  add('Attached: (.+)', function (m) { return 'Dilampirkan: ' + m[1]; });
  add('Waits until: (.+)', function (m) { return 'Menunggu sehingga: ' + m[1]; });
  add('opens (.+?)(?:\\. skips (.+))?', function (m) { return 'membuka ' + m[1] + (m[2] ? '. melangkau ' + m[2] : ''); });
  add('skips (.+)', function (m) { return 'melangkau ' + m[1]; });
  add('After: (.+)', function (m) { return 'Selepas: ' + m[1]; });
  add('Outcome of “([^”]+)”: (.+)', function (m) { return 'Hasil “' + m[1] + '”: ' + m[2]; });
  add('Outcome: (.+)', function (m) { return 'Hasil: ' + m[1]; });
  add('Opens when (.+)', function (m) {
    var list = mapList(m[1], ', or ', function (p) { var x = /^“(.+)” ends as (.+)$/.exec(p); return x ? '“' + x[1] + '” berakhir dengan ' + x[2] : null; }, ', atau ');
    return list ? 'Dibuka apabila ' + list : null;
  });
  add('(?:(.+), )?(Subordinate Court|High Court|Court of Appeal), ' + DATE, function (m) { return (m[1] ? m[1] + ', ' : '') + LEVEL[m[2]] + ', ' + date(m[3]); });

  /* Bundles */
  add('p\\. (\\d+)', function (m) { return 'm.s. ' + m[1]; });
  add('pp\\. (\\d+) to (\\d+)', function (m) { return 'm.s. ' + m[1] + ' hingga ' + m[2]; });
  add('Tick “Checked” on each row after checking it\\. (\\d+) rows? left\\.', function (m) { return 'Tandakan “Disemak” pada setiap baris selepas menyemaknya. Tinggal ' + m[1] + ' baris.'; });
  add('Reading document (\\d+) of (\\d+)\\.', function (m) { return 'Membaca dokumen ' + m[1] + ' daripada ' + m[2] + '.'; });
  add('(“[^”]+”) is no longer in the case folder\\.', function (m) { return m[1] + ' tidak lagi ada dalam folder kes.'; });
  add('(“[^”]+”) is not a PDF or a picture\\. Save it as a PDF, add that to the case folder and use it here\\.', function (m) { return m[1] + ' bukan PDF atau gambar. Simpan sebagai PDF, tambah ke folder kes dan gunakannya di sini.'; });
  add('(“[^”]+”) could not be fetched from the server\\.', function (m) { return m[1] + ' tidak dapat diambil daripada pelayan.'; });
  add('(“[^”]+”) is locked with a password or damaged\\. Print it to a new PDF and use that\\.', function (m) { return m[1] + ' dikunci dengan kata laluan atau rosak. Cetak ke PDF baharu dan gunakan PDF itu.'; });
  add('(“[^”]+”) could not be read as a picture\\.', function (m) { return m[1] + ' tidak dapat dibaca sebagai gambar.'; });
  add('Downloaded: (\\d+) pages? after the index\\.', function (m) { return 'Dimuat turun: ' + m[1] + ' muka surat selepas indeks.'; });
  add('The page count of (\\d+) documents? was corrected from the file itself, so check the index once more\\.', function (m) {
    return 'Bilangan muka surat ' + m[1] + ' dokumen telah dibetulkan berdasarkan fail itu sendiri, jadi semak indeks sekali lagi.';
  });

  /* Settings */
  add('(.*) Maintenance mode is on: only the people who look after the settings can ask questions\\.', function (m) {
    return tr(m[1]) + ' Mod penyelenggaraan dihidupkan: hanya pengguna yang menguruskan tetapan boleh bertanya soalan.';
  });
  add('Not saved\\. (.+)', function (m) { var why = translate(m[1], API); return why ? 'Tidak disimpan. ' + why : null; });
  add('Right now this shows as ' + DATE + ', ' + TIME + '\\.', function (m) { return 'Sekarang ia dipaparkan sebagai ' + date(m[1]) + ', ' + m[2] + '.'; });
  add('Connected\\. The key is kept in the \\.env file on the server and is never shown here\\. Model in use: (.+)\\.', function (m) {
    return 'Disambungkan. Kunci disimpan dalam fail .env pada pelayan dan tidak pernah dipaparkan di sini. Model yang digunakan: ' + m[1] + '.';
  });
  add('About US\\$([\\d.,]+)( \\(RM [\\d.,]+\\))? for (\\d+) answers?(?:, of the RM ([\\d,]+) limit|(\\. The limit is not counted until a rate is given))?\\. An estimate from list prices: the Claude Console has the bill\\.', function (m) {
    return 'Kira-kira US$' + m[1] + (m[2] || '') + ' untuk ' + m[3] + ' jawapan' + (m[4] ? ', daripada had RM ' + m[4] : m[5] ? '. Had tidak dikira sehingga kadar diberikan' : '') +
      '. Anggaran berdasarkan harga senarai: bil sebenar ada di Claude Console.';
  });
  /* The check of the law library against the publishers */
  function lawsWaiting(s) {
    var m = /^ (\d+) new law texts? came with the application and (?:is|are) not in the library yet: Check for updates puts (?:it|them) in\.$/.exec(s || '');
    return !s ? '' : m ? ' ' + m[1] + ' teks undang-undang baharu tiba bersama aplikasi dan belum ada dalam pustaka: Semak kemas kini akan memasukkannya.' : null;
  }
  add('Last check: ' + DAYW + ', ' + TIME + '\\. (\\d+) unchanged, (\\d+) changed at the publisher, (\\d+) could not be checked\\.( .+)?', function (m) {
    var tail = lawsWaiting(m[6]);
    return tail === null ? null : 'Semakan terakhir: ' + day(m[1]) + ', ' + m[2] + '. ' + m[3] + ' tidak berubah, ' + m[4] + ' berubah di laman penerbit, ' + m[5] + ' tidak dapat disemak.' + tail;
  });
  add('Not checked yet\\.( .+)', function (m) { var tail = lawsWaiting(m[1]); return tail === null ? null : 'Belum disemak.' + tail; });
  add('Checking: (\\d+) of (\\d+) laws?\\. Started by (.+)\\.', function (m) { return 'Sedang menyemak: ' + m[1] + ' daripada ' + m[2] + ' undang-undang. Dimulakan oleh ' + m[3] + '.'; });
  add('Checking: (\\d+) of (\\d+) laws?\\. Started automatically\\.', function (m) { return 'Sedang menyemak: ' + m[1] + ' daripada ' + m[2] + ' undang-undang. Dimulakan secara automatik.'; });
  add('(?:About (a minute|\\d+ minutes) left\\. )?The publishers’ websites are asked slowly, as they request\\. You can carry on with other work: the check goes on, and the side bar shows how far it has got\\.', function (m) {
    return (m[1] ? 'Kira-kira ' + (m[1] === 'a minute' ? 'seminit' : m[1].replace(' minutes', ' minit')) + ' lagi. ' : '') +
      'Laman web penerbit ditanya secara perlahan, seperti yang dimintanya. Anda boleh meneruskan kerja lain: semakan terus berjalan, dan bar sisi menunjukkan kemajuannya.';
  });
  add('(\\d+) of (\\d+) details filled', function (m) { return m[1] + ' daripada ' + m[2] + ' butiran diisi'; });
  add('(\\d+) not checked yet', function (m) { return m[1] + ' belum disemak'; });
  add('(\\d+) changed at the publisher', function (m) { return m[1] + ' berubah di laman penerbit'; });
  add('(\\d+) of (\\d+) chats?', function (m) { return m[1] + ' daripada ' + m[2] + ' chat'; });
  add('(\\d+) chats?', function (m) { return m[1] + ' chat'; });
  add('(\\d+) cases? overdue\\.', function (m) { return m[1] + ' kes lewat.'; });
  add('(\\d+) more under Case\\.', function (m) { return m[1] + ' lagi di bawah Kes.'; });
  add('Law check (\\d+)%', function (m) { return 'Semakan ' + m[1] + '%'; });
  add('The law library has been checked: (\\d+) laws? changed at the publisher\\. Settings, AI lists them\\.', function (m) { return 'Pustaka undang-undang telah disemak: ' + m[1] + ' undang-undang berubah di laman penerbit. Tetapan, AI menyenaraikannya.'; });
  add('Checked against the publisher’s website on ' + DATE + ': the file this text was taken from is still the one published\\.', function (m) { return 'Disemak dengan laman web penerbit pada ' + date(m[1]) + ': fail tempat teks ini diambil masih fail yang diterbitkan.'; });
  add('The publisher’s page for this law now links another file, “(.+)”\\. It may have published a new text\\.', function (m) { return 'Halaman penerbit untuk undang-undang ini kini memautkan fail lain, “' + m[1] + '”. Ia mungkin telah menerbitkan teks baharu.'; });
  add('The publisher’s website answered with an error \\(HTTP (\\d+)\\)\\.', function (m) { return 'Laman web penerbit menjawab dengan ralat (HTTP ' + m[1] + ').'; });
  add('The file on the publisher’s website is not the one this text was taken from: it is ([\\d,]+) bytes now and was ([\\d,]+)\\.(?: The publisher dates it (.+)\\.)?', function (m) {
    return 'Fail di laman web penerbit bukan fail tempat teks ini diambil: saiznya kini ' + m[1] + ' bait, dahulu ' + m[2] + '.' + (m[3] ? ' Penerbit menarikhkannya ' + m[3] + '.' : '');
  });
  add('The publisher’s website now gives another date for the file this text was taken from, (.+), so the file may have been replaced\\.', function (m) { return 'Laman web penerbit kini memberikan tarikh lain bagi fail tempat teks ini diambil, ' + m[1] + ', jadi fail itu mungkin telah diganti.'; });
  add('The library keeps its text of (?:this law|these laws) until a new one arrives with an update of the application\\. Until then the assistant says the text may be out of date\\. Clear a mark once you have compared the library’s text with the publisher’s and it is still right\\.', function () {
    return 'Pustaka mengekalkan teks undang-undang ini sehingga teks baharu tiba bersama kemas kini aplikasi. Sehingga itu, pembantu memaklumkan bahawa teks itu mungkin sudah lapuk. Padam tanda selepas anda membandingkan teks pustaka dengan teks penerbit dan ia masih betul.';
  });
  add('Clear the mark on “(.+)”\\?', function (m) { return 'Padam tanda pada “' + m[1] + '”?'; });
  add('The mark on “(.+)” is cleared\\.', function (m) { return 'Tanda pada “' + m[1] + '” telah dipadam.'; });
  add(DAYW + ', ' + TIME + '\\. ' + SIZE + ', started by (.+)\\.', function (m) { return day(m[1]) + ', ' + m[2] + '. ' + m[3] + ', dimulakan oleh ' + (STARTER[m[4]] || m[4]) + '.'; });
  add(SIZE + ' in (\\d+) files?(?:\\. ' + SIZE + ' free on the server[’\']s disk)?\\.', function (m) { return m[1] + ' dalam ' + m[2] + ' fail' + (m[3] ? '. ' + m[3] + ' kosong pada cakera pelayan' : '') + '.'; });
  add('Use at least (\\d+) characters\\. A few unrelated words are easier to remember than symbols\\.', function (m) {
    return 'Gunakan sekurang-kurangnya ' + m[1] + ' aksara. Beberapa perkataan yang tidak berkaitan lebih mudah diingat daripada simbol.';
  });
  add('Use at least (\\d+) characters\\.', function (m) { return 'Gunakan sekurang-kurangnya ' + m[1] + ' aksara.'; });
  add('Use at least (\\d+) characters for the password\\.', function (m) { return 'Gunakan sekurang-kurangnya ' + m[1] + ' aksara untuk kata laluan.'; });
  add('Password, at least (\\d+) characters', function (m) { return 'Kata laluan, sekurang-kurangnya ' + m[1] + ' aksara'; });
  add('Signed in as (.+)\\.', function (m) { return 'Log masuk sebagai ' + m[1] + '.'; });
  add('(.+) \\(you\\)', function (m) { return m[1] + ' (anda)'; });

  /* Sign-in */
  add('The email address or password is not right\\. You have (\\d+) attempts? left before sign-in is paused for (\\d+) minutes?\\.', function (m) {
    return 'Alamat e-mel atau kata laluan tidak betul. Anda ada ' + m[1] + ' percubaan lagi sebelum log masuk dijeda selama ' + m[2] + ' minit.';
  });
  add('You were signed out after (\\d+) minutes? without activity\\.', function (m) { return 'Anda telah dilog keluar selepas ' + m[1] + ' minit tanpa aktiviti.'; });
  add('Too many attempts\\. Sign-in is paused\\. Try again in (\\d+) minutes?\\.', function (m) { return 'Terlalu banyak percubaan. Log masuk dijeda. Cuba lagi dalam ' + m[1] + ' minit.'; });

  /* The server's stock validation sentences, where no wording of the app's own was given */
  add('The .+ field is required\\.', function () { return 'Medan ini wajib diisi.'; });
  add('The .+ field must be at least (\\d+) characters\\.', function (m) { return 'Medan ini mestilah sekurang-kurangnya ' + m[1] + ' aksara.'; });
  add('The .+ field must not be greater than (\\d+) characters\\.', function (m) { return 'Medan ini tidak boleh melebihi ' + m[1] + ' aksara.'; });
  add('The .+ field must be at least ([\\d.]+)\\.', function (m) { return 'Medan ini mestilah sekurang-kurangnya ' + m[1] + '.'; });
  add('The .+ field must not be greater than ([\\d.]+)\\.', function (m) { return 'Medan ini tidak boleh melebihi ' + m[1] + '.'; });
  add('The .+ field confirmation does not match\\.', function () { return 'Pengesahan medan ini tidak sepadan.'; });
  add('The .+ field must be a valid email address\\.', function () { return 'Medan ini mestilah alamat e-mel yang sah.'; });
  add('The .+ field must be a number\\.', function () { return 'Medan ini mestilah nombor.'; });
  add('The selected .+ is invalid\\.', function () { return 'Pilihan ini tidak sah.'; });

  /* Log: what happened and its detail */
  add('Attached (\\d+) files? to a question', function (m) { return 'Melampirkan ' + m[1] + ' fail pada soalan'; });
  add('(\\d+) wrong passwords for (.+)', function (m) { return m[1] + ' kata laluan salah untuk ' + m[2]; }, LOG);
  add('(\\d+) wrong codes', function (m) { return m[1] + ' kod salah'; }, LOG);
  add('Idle for (\\d+) minutes?', function (m) { return 'Tidak aktif selama ' + m[1] + ' minit'; }, LOG);
  add('This device(, kept signed in)?(?:\\. (?:(With a code from the app)|With a recovery code, (\\d+) left))?', function (m) {
    return 'Peranti ini' + (m[1] ? ', log masuk dikekalkan' : '') + (m[2] ? '. Dengan kod daripada aplikasi' : m[3] ? '. Dengan kod pemulihan, tinggal ' + m[3] : '');
  }, LOG);
  add('(\\d+) older than (\\d+) years?', function (m) { return m[1] + ' lebih lama daripada ' + m[2] + ' tahun'; }, LOG);
  add('(.+): (\\d+) (?:person|people)', function (m) { return m[1] + ': ' + m[2] + ' orang'; }, LOG);
  add('(General|Security|AI): (.*)', function (m) {
    return SECTION[m[1]] + ': ' + mapList(m[2], ', ', function (p) { return X[norm(p)] || p; }, ', ');
  }, LOG);
  add('(.+): ((?:name|email address|role to (?:Admin|Partner|Staff)|account turned on|account turned off|new password|two-step verification turned off)(?:, (?:name|email address|role to (?:Admin|Partner|Staff)|account turned on|account turned off|new password|two-step verification turned off))*)', function (m) {
    return m[1] + ': ' + mapList(m[2], ', ', function (p) { return PERSON_DID[p] || (p.indexOf('role to ') === 0 ? 'peranan kepada ' + ROLE[p.slice(8)] : p); }, ', ');
  }, LOG);
  add('(.+) \\((Admin|Partner|Staff)\\)', function (m) { return m[1] + ' (' + ROLE[m[2]] + ')'; }, LOG);
  add('(.+), (\\d+) pages', function (m) { return m[1] + ', ' + m[2] + ' muka surat'; }, LOG);

  /* Why the server refused a file: the words after "was not added: it". */
  var REASONS = [
    [/^is not a PDF file\.$/, function () { return 'bukan fail PDF.'; }],
    [/^is password-protected or encrypted, and Claude cannot read such a PDF\. Save a copy without the protection, then attach it\.$/, function () { return 'dilindungi kata laluan atau disulitkan, dan Claude tidak dapat membaca PDF sebegitu. Simpan satu salinan tanpa perlindungan, kemudian lampirkannya.'; }],
    [/^has ([\d,]+) pages\. Claude reads up to ([\d,]+) pages at a time, so split it into smaller PDFs\.$/, function (m) { return 'mempunyai ' + m[1] + ' muka surat. Claude membaca sehingga ' + m[2] + ' muka surat pada satu masa, jadi pecahkannya kepada PDF yang lebih kecil.'; }],
    [/^is not a PNG or JPG picture\.$/, function () { return 'bukan gambar PNG atau JPG.'; }],
    [/^is too large a picture for the server to resize \((\d+) × (\d+) pixels\)\. Save it smaller, then attach it\.$/, function (m) { return 'ialah gambar yang terlalu besar untuk diubah saiz oleh pelayan (' + m[1] + ' × ' + m[2] + ' piksel). Simpan dalam saiz yang lebih kecil, kemudian lampirkannya.'; }],
    [/^could not be read as a picture\. Save it again as JPG or PNG, then attach it\.$/, function () { return 'tidak dapat dibaca sebagai gambar. Simpan semula sebagai JPG atau PNG, kemudian lampirkannya.'; }],
    [/^has no text that could be read\. If it is a scan, attach it as a PDF or a picture instead\.$/, function () { return 'tiada teks yang boleh dibaca. Jika ia imbasan, lampirkan sebagai PDF atau gambar.'; }],
    [/^has more text than one question can carry \(about ([\d,]+) characters; the limit is ([\d,]+)\)\. Attach only the part you need\.$/, function (m) { return 'mempunyai lebih banyak teks daripada yang boleh dibawa oleh satu soalan (kira-kira ' + m[1] + ' aksara; hadnya ' + m[2] + '). Lampirkan hanya bahagian yang anda perlukan.'; }],
    [/^is not a text file\.$/, function () { return 'bukan fail teks.'; }],
    [/^could not be opened\. Open it in (Word|Excel|PowerPoint), save it again, then attach it\.$/, function (m) { return 'tidak dapat dibuka. Buka dalam ' + m[1] + ', simpan semula, kemudian lampirkannya.'; }],
    [/^is too large to read\. Split it into smaller files, or save it as a PDF\.$/, function () { return 'terlalu besar untuk dibaca. Pecahkannya kepada fail yang lebih kecil, atau simpan sebagai PDF.'; }],
    [/^is not a Word document\. Save it as \.docx in Word, then attach it\.$/, function () { return 'bukan dokumen Word. Simpan sebagai .docx dalam Word, kemudian lampirkannya.'; }],
    [/^is not a PowerPoint presentation\. Save it as \.pptx in PowerPoint, then attach it\.$/, function () { return 'bukan persembahan PowerPoint. Simpan sebagai .pptx dalam PowerPoint, kemudian lampirkannya.'; }],
    [/^is not an Excel workbook\. Save it as \.xlsx in Excel, then attach it\.$/, function () { return 'bukan buku kerja Excel. Simpan sebagai .xlsx dalam Excel, kemudian lampirkannya.'; }]
  ];
  function reason(text) {
    for (var i = 0, m; i < REASONS.length; i++) if ((m = REASONS[i][0].exec(text))) return REASONS[i][1](m);
    return null;
  }

  /* ---------- Looking a string up ---------- */
  /* Curly and straight apostrophes are the same word, and a line break in the page's source is a space. */
  function norm(s) { return s.replace(/[\u2018\u2019]/g, '\'').replace(/\s+/g, ' '); }
  var X = Object.create(null), MALAY = Object.create(null), i;
  for (i = 0; i < PAIRS.length; i += 2) { X[norm(PAIRS[i])] = PAIRS[i + 1]; MALAY[PAIRS[i + 1]] = true; }

  var API = { api: true };
  var IDS = { 'person-title': true };
  var cache = Object.create(null), cached = 0, recent = Object.create(null);

  function allowed(opt, c) {
    if (c.api) return true;
    if (!opt) return true;
    if (opt.attr) return !!c.attr;
    if (c.attr) return false;
    if (opt.id) return c.id === opt.id;
    if (opt.who) return !!c.who;
    if (opt.log) return !!c.log;
    if (opt.title) return !!c.title;
    return true;
  }
  /* One whole string: the list of pairs first, then the patterns. Gives null when there is no Malay for it. */
  function one(s, c, part) {
    var n = norm(s), v, p, m, k;
    if (c.th && TH_PAIRS[n]) return TH_PAIRS[n];
    v = X[n];
    if (v !== undefined) return v;
    if (c.exactOnly || s.length > 1200) return null;
    for (k = 0; k < PATTERNS.length; k++) {
      p = PATTERNS[k];
      if (!allowed(p.opt, c) || (part && p.whole)) continue;
      m = p.re.exec(s);
      if (m) { v = p.fn(m); if (v != null) return v; }
    }
    return null;
  }
  /* Several messages put in one line ("Not added: … . A PDF can be up to …"): each must be a known message, or nothing is changed. */
  function several(s, c) {
    var parts = [], re = /[.!?…]\s+/g, last = 0, m, out = [], a, b, piece, v;
    while ((m = re.exec(s))) { parts.push(s.slice(last, m.index + 1)); last = re.lastIndex; }
    if (last < s.length) parts.push(s.slice(last));
    if (parts.length < 2 || parts.length > 16) return null;
    for (a = 0; a < parts.length;) {
      v = null;
      for (b = parts.length; b > a; b--) {
        if (a === 0 && b === parts.length) continue;
        piece = parts.slice(a, b).join(' ');
        v = one(piece, c, true);
        if (v != null) break;
      }
      if (v == null) return null;
      out.push(v); a = b;
    }
    return out.join(' ');
  }
  function translate(s, c) {
    c = c || API;
    var key = (c.api ? '*' : '') + (c.attr ? 'a' : '') + (c.exactOnly ? 'x' : '') + (c.log ? 'l' : '') + (c.who ? 'w' : '') + (c.th ? 'h' : '') + (c.title ? 't' : '') +
      '|' + (IDS[c.id] ? c.id : '') + '|' + s;
    var v = cache[key];
    if (v !== undefined) return v || null;
    v = one(s, c);
    if (v == null && !c.attr && !c.exactOnly && !c.title && s.length <= 1200 && /[.!?…]\s/.test(s)) v = several(s, c);
    if (v === s) v = null;
    if (cached++ > 4000) { cache = Object.create(null); recent = Object.create(null); cached = 0; }
    cache[key] = v || false;
    if (v) recent[v] = true;
    return v;
  }
  /* For a piece inside a pattern: the Malay if there is one, otherwise the piece as it is. */
  function tr(s) { return translate(s, API) || s; }

  /* ---------- Putting it on the page ---------- */
  var doc = null, observer = null, threadEl = null, titleEl = null;
  var ATTRS = ['placeholder', 'title', 'aria-label'];
  /* Free text that people or Claude wrote: never looked at. */
  var SKIP_CLASS = ['paper', 'draft-body', 'draft-title', 'h-title', 'file-link', 'chip', 'question', 'queued-text', 's-name', 'out-name', 'note'];
  /* The app's own labels inside the chat thread, used only when THREAD_UI is on. */
  var CHROME_CLASS = ['who', 'usage', 'turn-note', 'thread-wait', 'arch-bar', 'arch-end', 'draft-head', 'status', 'src-more', 'notes', 'ref', 'thought', 'wf-lines', 'wf-note', 'lib-title', 'lib-label'];

  function classOf(n) { var c = n.getAttribute && n.getAttribute('class'); return c ? ' ' + c + ' ' : ''; }
  function hasAny(cl, list) { for (var k = 0; k < list.length; k++) if (cl.indexOf(' ' + list[k] + ' ') > -1) return true; return false; }
  function nameCell(n, cl) {
    if (n.nodeName !== 'BUTTON' || cl.indexOf(' link ') < 0) return false;
    var c = n.getAttribute('data-c');
    return n.hasAttribute('data-case') || n.hasAttribute('data-chatfolder') || c === 'open' || c === 'b-open' || n.getAttribute('data-t') === 'open';
  }
  /* Where a piece of text sits. Gives null when it must be left alone. */
  function contextOf(el, attr) {
    var c = { attr: attr, exactOnly: false, log: false, who: false, th: el.nodeName === 'TH', title: el.nodeName === 'TITLE', id: el.id || '' };
    var button = false, chrome = false, n, cl, id;
    for (n = el; n && n.nodeType === 1; n = n.parentNode) {
      cl = classOf(n); id = n.id;
      if (n.getAttribute('translate') === 'no') return null;
      if (cl) {
        if (hasAny(cl, SKIP_CLASS)) return null;
        if (cl.indexOf(' who ') > -1) c.who = true;
        if (cl.indexOf(' crumbs ') > -1) c.exactOnly = true;
        if (THREAD_UI && hasAny(cl, CHROME_CLASS)) chrome = true;
        if (nameCell(n, cl)) return null;
      }
      if (n.nodeName === 'BUTTON') button = true;
      else if (n.nodeName === 'H1') c.exactOnly = true;
      if (id) {
        if (id === 'thread') { if (!chrome) return null; }
        else if (id === 'suggest') { if (n !== el) return null; }
        else if (id === 'picked') return null;
        else if (id === 'panel-list') { if (button) return null; }
        else if (id === 'log-body') c.log = true;
      }
    }
    return c;
  }
  /* The settings forms name a changed field by the text of its label, and the app looks for two of those names.
     The English name is kept on the field before its label is translated, so that still works. */
  function keepFieldName(label) {
    var field = label.control || (label.getAttribute('for') && doc.getElementById(label.getAttribute('for')));
    if (!field || !field.getAttribute || field.getAttribute('data-name')) return;
    for (var n = field; n && n.nodeType === 1; n = n.parentNode) {
      if (classOf(n).indexOf(' set-panel ') > -1) { field.setAttribute('data-name', label.textContent.replace('*', '').replace(/\s+/g, ' ').trim()); return; }
    }
  }
  function textNode(node) {
    var raw = node.nodeValue, s, parent, c, v, a, b, n, hops;
    if (!raw || raw.length < 2 || !/[A-Za-z]/.test(raw)) return;
    s = raw.trim();
    if (!s || MALAY[s] || recent[s]) return;
    parent = node.parentNode;
    if (!parent || parent.nodeType !== 1) return;
    if (parent.nodeName === 'SCRIPT' || parent.nodeName === 'STYLE' || parent.nodeName === 'TEXTAREA' || parent.nodeName === 'NOSCRIPT') return;
    c = contextOf(parent, false);
    if (!c) return;
    v = translate(s, c);
    if (!v) return;
    /* An option with no value sends its text: keep the English as its value, since the app and the server go by it. */
    if (parent.nodeName === 'OPTION' && !parent.hasAttribute('value')) parent.setAttribute('value', norm(s));
    for (n = parent, hops = 0; n && n.nodeType === 1 && hops < 4; n = n.parentNode, hops++) if (n.nodeName === 'LABEL') { keepFieldName(n); break; }
    a = raw.length - raw.replace(/^\s+/, '').length; b = raw.replace(/\s+$/, '').length;
    node.nodeValue = raw.slice(0, a) + v + raw.slice(b);
  }
  function attribute(el, name, c) {
    var raw = el.getAttribute(name), s, v;
    if (!raw || !/[A-Za-z]/.test(raw)) return;
    s = raw.trim();
    if (!s || MALAY[s] || recent[s]) return;
    c = c || contextOf(el, true);
    if (!c) return;
    v = translate(s, c);
    if (v) el.setAttribute(name, v);
  }
  function attributes(el) {
    var c, k, v;
    for (k = 0; k < ATTRS.length; k++) {
      if (!el.hasAttribute(ATTRS[k])) continue;
      if (c === undefined) c = contextOf(el, true);
      if (!c) return;
      attribute(el, ATTRS[k], c);
    }
    /* An example question on Home is asked as it is shown. */
    if (el.nodeName === 'BUTTON' && el.hasAttribute('data-ask') && el.parentNode && el.parentNode.parentNode && el.parentNode.parentNode.parentNode &&
        classOf(el.parentNode.parentNode.parentNode).indexOf(' examples ') > -1) {
      v = X[norm(el.getAttribute('data-ask'))];
      if (v) el.setAttribute('data-ask', v);
    }
  }
  function closed(el) {
    var name = el.nodeName, cl;
    if (name === 'SCRIPT' || name === 'STYLE' || name === 'svg' || name === 'SVG' || name === 'TEXTAREA') return true;
    if (el.id === 'thread' && !THREAD_UI) return true;
    cl = classOf(el);
    return !!cl && (cl.indexOf(' paper ') > -1 || cl.indexOf(' draft-body ') > -1);
  }
  function walk(node) {
    var child, next;
    if (node.nodeType === 3) { textNode(node); return; }
    if (node.nodeType !== 1) return;
    attributes(node);
    if (closed(node)) return;
    for (child = node.firstChild; child; child = next) { next = child.nextSibling; walk(child); }
  }
  function inThread(node) {
    if (!threadEl || !threadEl.parentNode) threadEl = doc.getElementById('thread');
    return !!threadEl && (threadEl === node || threadEl.contains(node));
  }
  function pageTitle() {
    var now = doc.title, v = now && translate(now.trim(), { title: true, id: '' });
    if (v) doc.title = v;
  }
  function onMutations(records) {
    var k, r, t, j, n, there;
    for (k = 0; k < records.length; k++) {
      r = records[k]; t = r.target;
      if (titleEl && (t === titleEl || t.parentNode === titleEl)) { pageTitle(); continue; }
      there = inThread(t);
      if (there && !THREAD_UI) continue;
      if (r.type === 'childList') {
        for (j = 0; j < r.addedNodes.length; j++) {
          n = r.addedNodes[j];
          if (n.nodeType === 3) textNode(n);
          else if (n.nodeType === 1) {
            /* A paragraph of an answer, redrawn many times a second while it arrives. */
            if (there && classOf(n).indexOf(' ans ') > -1 && classOf(n).indexOf(' full ') < 0) continue;
            walk(n);
          }
        }
      } else if (r.type === 'characterData') textNode(t);
      else if (r.type === 'attributes') attribute(t, r.attributeName);
    }
    /* What this file wrote itself is not looked at again. */
    if (observer) observer.takeRecords();
  }
  function start(d) {
    doc = d;
    doc.documentElement.lang = 'ms';
    var labels = doc.querySelectorAll ? doc.querySelectorAll('.set-panel label') : [], k;
    for (k = 0; k < labels.length; k++) keepFieldName(labels[k]);
    walk(doc.body);
    pageTitle();
    if (typeof MutationObserver === 'undefined') return;
    observer = new MutationObserver(onMutations);
    observer.observe(doc.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRS });
    titleEl = doc.querySelector('title');
    if (titleEl) observer.observe(titleEl, { childList: true, characterData: true, subtree: true });
  }

  var api = {
    /* The Malay for one whole interface string, or the string itself when there is none. */
    t: function (s) { return translate(String(s), API) || String(s); }
  };
  if (typeof module !== 'undefined' && module.exports) {
    module.exports = { t: api.t, translate: translate, start: start, walk: walk, onMutations: onMutations, pairs: PAIRS, patterns: PATTERNS, keep: KEEP,
      setThreadUi: function (on) { THREAD_UI = !!on; } };
  }
  if (typeof document !== 'undefined') {
    global.LangMs = api;
    if (document.body) start(document);
    else document.addEventListener('DOMContentLoaded', function () { start(document); });
  }
})(typeof window !== 'undefined' ? window : this);
