# Free document tools, and how to call them from PHP

The hub does not ship any document tools. When a page needs to merge PDFs, read the text
out of a scanned page, make a thumbnail or turn a Word file into a PDF, these free
programs do the work, and the page calls them.

## When you need these

- **Merging or splitting PDFs** (a packing list plus a delivery note in one file):
  poppler's `pdfunite` / `pdfseparate`, or qpdf.
- **Reading text out of a PDF** (search, or pulling an order number out of a document):
  poppler's `pdftotext`. If that returns nothing, the PDF is a scan (a picture of text):
  turn the pages into images with `pdftoppm` and read them with Tesseract (OCR, optical
  character recognition).
- **Thumbnails and previews**: `pdftoppm` for the first page of a PDF; ImageMagick to
  resize photos and images.
- **Shrinking a large PDF** (scans that are too big to e-mail): Ghostscript.
- **Office files to PDF** (a .docx or .xlsx someone uploads): LibreOffice, run without a
  window.

## The tools

| Tool | What it is for | Windows (where to get it, how to install) | Ubuntu package | Licence (all free of charge) |
|---|---|---|---|---|
| poppler | `pdfunite` (merge), `pdfseparate` (split), `pdftotext` (text), `pdftoppm` (page → image), `pdfinfo` (page count, size) | zip from <https://github.com/oschwartz10612/poppler-windows/releases>; extract to `C:\tools\poppler`; the programs are in `C:\tools\poppler\Library\bin` | `poppler-utils` | GPL |
| qpdf | merge, split, rotate, repair, remove a known password | installer or zip from <https://github.com/qpdf/qpdf/releases> (the `msvc64` build); programs in its `bin` folder | `qpdf` | Apache 2.0 |
| Ghostscript | shrink PDFs, convert PostScript, flatten | installer from <https://ghostscript.com> → Download (the AGPL release, 64-bit); the program is `gswin64c.exe` in `C:\Program Files\gs\gs<version>\bin` | `ghostscript` (program `gs`) | AGPL (free; a commercial licence exists for products you sell) |
| Tesseract | OCR: text out of images and scans; can write a searchable PDF | installer from <https://github.com/UB-Mannheim/tesseract/wiki>; tick extra languages during install; program in `C:\Program Files\Tesseract-OCR` | `tesseract-ocr`, plus a language pack such as `tesseract-ocr-spa` | Apache 2.0 |
| ImageMagick | resize, crop, convert images; thumbnails | installer from <https://imagemagick.org/script/download.php> (Windows, x64, "dll" build); tick "Add application directory to your system path" | `imagemagick` | ImageMagick License (Apache-style) |
| LibreOffice | Word, Excel and PowerPoint files → PDF, without opening a window | installer from <https://www.libreoffice.org>; program `C:\Program Files\LibreOffice\program\soffice.exe` | `libreoffice-writer`, `libreoffice-calc` (add `--no-install-recommends` to keep it smaller) | MPL 2.0 |

Ubuntu, all at once:

```bash
sudo apt install poppler-utils qpdf ghostscript tesseract-ocr imagemagick
sudo apt install --no-install-recommends libreoffice-writer libreoffice-calc
```

**Windows PATH:** add each program folder to the system PATH (the same way as `C:\php` in
[install-windows.md](install-windows.md)), or call the program by its full path. Apache, as
a Windows service, only sees PATH changes after Windows restarts, so full paths are the
safer choice from PHP.

## `magick` or `convert`

- **Windows:** always `magick`. Windows has its own `convert.exe` (a disk tool) in
  `C:\Windows\System32`, which wins if you type `convert`.
- **Ubuntu 24.04:** its `imagemagick` package is version 6, whose command is `convert`;
  `magick` does not exist there. Ubuntu's ImageMagick also refuses to read PDF files by
  default (a security setting), so make PDF thumbnails with `pdftoppm` instead.

## Calling a tool from PHP

Two rules: never paste a file name or any user input straight into a command, and give
every call a time limit so a stuck program cannot hang the page.

The safest way is to pass the command as a **list** (program first, then one entry per
argument). PHP then starts the program directly, with no shell in between, so a file name
cannot smuggle in a second command. This helper works on Windows and Linux:

```php
/**
 * Run a command-line program with a time limit.
 * $args: the program first, then one entry per argument.
 * Returns [exit code, output, errors]. Exit code 0 means it worked; -1 means it ran out of
 * time or could not be started.
 */
function run_tool(array $args, int $timeoutSeconds = 60): array
{
    $out = tempnam(sys_get_temp_dir(), 'out');
    $err = tempnam(sys_get_temp_dir(), 'err');
    // Output goes to temporary files: pipes can block on Windows and defeat the time limit.
    $proc = @proc_open($args, [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']], $pipes);
    if (!is_resource($proc)) {
        @unlink($out);
        @unlink($err);
        return [-1, '', 'could not start ' . $args[0]];
    }
    fclose($pipes[0]);
    $deadline = microtime(true) + $timeoutSeconds;
    $code = -1;
    while (true) {
        $status = proc_get_status($proc);
        if (!$status['running']) {
            $code = $status['exitcode'];
            break;
        }
        if (microtime(true) > $deadline) {
            proc_terminate($proc);
            break;
        }
        usleep(100000);
    }
    proc_close($proc);
    $result = [$code, (string) file_get_contents($out), (string) file_get_contents($err)];
    @unlink($out);
    @unlink($err);
    return $result;
}
```

Examples (on Windows, use the full path to the program where noted above):

```php
// Merge two PDFs
[$code, , $err] = run_tool(['pdfunite', $first, $second, $merged]);

// The text of a PDF ('-' = print it instead of writing a file)
[$code, $text] = run_tool(['pdftotext', '-layout', $pdf, '-']);

// A PNG thumbnail of page 1, 100 dots per inch, written to $base . '.png'
run_tool(['pdftoppm', '-png', '-r', '100', '-f', '1', '-l', '1', '-singlefile', $pdf, $base]);

// How many pages
[, $info] = run_tool(['pdfinfo', $pdf]);
preg_match('/^Pages:\s+(\d+)/m', $info, $m);

// Merge with qpdf
run_tool(['qpdf', '--empty', '--pages', $first, $second, '--', $merged]);

// Shrink a PDF (Windows: gswin64c instead of gs)
run_tool(['gs', '-sDEVICE=pdfwrite', '-dPDFSETTINGS=/ebook', '-dNOPAUSE', '-dBATCH', '-dQUIET', '-sOutputFile=' . $small, $pdf], 120);

// OCR an image into a searchable PDF ($base . '.pdf'); 'eng' or 'spa' etc.
run_tool(['tesseract', $png, $base, '-l', 'eng', 'pdf'], 120);

// A 300-pixel thumbnail (Windows: 'magick'; Ubuntu 24.04: 'convert')
run_tool([PHP_OS_FAMILY === 'Windows' ? 'magick' : 'convert', $photo, '-resize', '300x300', $thumb]);

// Word file to PDF in $outDir. The profile folder must be writable by the web server.
run_tool(['soffice', '-env:UserInstallation=file:///tmp/lo-profile', '--headless', '--convert-to', 'pdf', '--outdir', $outDir, $docx], 120);
```

For a quick call that finishes in a second, `exec()` with a string also works, as long as
**every** value is wrapped in `escapeshellarg()`:

```php
exec('pdfinfo ' . escapeshellarg($pdf) . ' 2>&1', $lines, $code);
```

Tips:

- Work in a fresh temporary folder per request (`sys_get_temp_dir()`), and delete it after.
- LibreOffice is slow to start (several seconds) and runs one conversion at a time per
  profile folder; give it a generous time limit. On Windows, use a Windows path in the
  profile setting, such as `file:///C:/Windows/Temp/lo-profile`.
- Check the exit code before trusting the output file.
