<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChatbotFileParserService
{
    public const MAX_UPLOAD_BYTES = 4194304; // 4 MB
    public const MAX_LENS_BYTES = 2621440; // 2.5 MB
    public const MAX_SPREADSHEET_ROWS = 50;
    public const MAX_IMAGE_DIMENSION = 1600;
    public const MAX_SOURCE_DIMENSION = 8000;
    public const QUARANTINE_TTL_SECONDS = 1200; // 20 menit

    /**
     * Validate, sanitize, hash, and store an uploaded file in private quarantine storage.
     */
    public function ingestUploadedFile(UploadedFile $file, int $userId): array
    {
        $this->cleanupExpiredQuarantineFiles();

        if (!$file->isValid()) {
            return ['success' => false, 'error' => 'Berkas gagal diunggah. Silakan pilih berkas kembali.'];
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_UPLOAD_BYTES) {
            return ['success' => false, 'error' => 'Ukuran berkas harus antara 1 byte hingga maksimal 4 MB.'];
        }

        $originalName = $this->sanitizeDisplayFilename((string) $file->getClientOriginalName());
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'csv', 'xlsx'];

        if (!in_array($ext, $allowedExt, true)) {
            return [
                'success' => false,
                'error' => 'Format berkas tidak didukung. Gunakan JPG, PNG, WEBP, PDF, CSV, atau XLSX.',
            ];
        }

        $realPath = $file->getRealPath();
        if (!$realPath || !is_file($realPath)) {
            return ['success' => false, 'error' => 'Berkas sementara tidak dapat dibaca server.'];
        }

        $rawBytes = @file_get_contents($realPath);
        if ($rawBytes === false || $rawBytes === '') {
            return ['success' => false, 'error' => 'Isi berkas kosong atau rusak.'];
        }

        $detectedMime = $this->detectRealMime($realPath, $rawBytes);
        $rawHash = hash('sha256', $rawBytes);

        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return $this->ingestImageBytes($rawBytes, $detectedMime, $userId, $originalName, $rawHash);
        }

        if ($ext === 'pdf') {
            if (strpos($rawBytes, '%PDF-') !== 0 || strpos($detectedMime, 'pdf') === false) {
                return ['success' => false, 'error' => 'Berkas bukan dokumen PDF yang valid.'];
            }

            $tempPath = $this->storeQuarantineBytes($userId, $rawBytes, 'pdf');
            return [
                'success' => true,
                'kind' => 'pdf',
                'mime' => 'application/pdf',
                'original_name' => $originalName,
                'temp_path' => $tempPath,
                'file_hash' => $rawHash,
                'binary' => $rawBytes,
                'is_image' => false,
            ];
        }

        if ($ext === 'csv') {
            $allowedCsvMimes = ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel', 'text/x-csv'];
            if (!in_array($detectedMime, $allowedCsvMimes, true) && strpos($detectedMime, 'text/') !== 0) {
                return ['success' => false, 'error' => 'Berkas CSV tidak memiliki format teks yang valid.'];
            }

            $parsed = $this->parseCsvBytes($rawBytes);
            if (!$parsed['success']) {
                return $parsed;
            }

            return [
                'success' => true,
                'kind' => 'spreadsheet',
                'format' => 'csv',
                'mime' => 'text/csv',
                'original_name' => $originalName,
                'temp_path' => null,
                'file_hash' => $rawHash,
                'headers' => $parsed['headers'],
                'rows' => $parsed['rows'],
                'total_rows' => $parsed['total_rows'],
                'truncated' => $parsed['truncated'],
                'injection_detected' => $parsed['injection_detected'],
                'is_image' => false,
            ];
        }

        // XLSX validation: must be a valid ZIP archive containing xl/workbook.xml.
        $allowedZipMimes = [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ];
        if (!in_array($detectedMime, $allowedZipMimes, true) || substr($rawBytes, 0, 2) !== 'PK') {
            return ['success' => false, 'error' => 'Berkas XLSX tidak valid atau rusak.'];
        }

        $parsed = $this->parseXlsxFile($realPath);
        if (!$parsed['success']) {
            return $parsed;
        }

        return [
            'success' => true,
            'kind' => 'spreadsheet',
            'format' => 'xlsx',
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'original_name' => $originalName,
            'temp_path' => null,
            'file_hash' => $rawHash,
            'headers' => $parsed['headers'],
            'rows' => $parsed['rows'],
            'total_rows' => $parsed['total_rows'],
            'truncated' => $parsed['truncated'],
            'injection_detected' => $parsed['injection_detected'],
            'is_image' => false,
        ];
    }

    /**
     * Validate and sanitize a base64 camera snapshot captured from the live Lens scanner.
     */
    public function ingestCameraDataUrl(string $dataUrl, int $userId): array
    {
        $this->cleanupExpiredQuarantineFiles();

        $trimmed = trim($dataUrl);
        if (!preg_match('/^data:(image\/(?:jpeg|jpg|png|webp));base64,([A-Za-z0-9+\/=\r\n]+)$/', $trimmed, $m)) {
            return ['success' => false, 'error' => 'Format tangkapan kamera tidak valid.'];
        }

        $rawBytes = base64_decode($m[2], true);
        if ($rawBytes === false || strlen($rawBytes) < 100) {
            return ['success' => false, 'error' => 'Gambar kamera kosong atau gagal didekode.'];
        }

        if (strlen($rawBytes) > self::MAX_LENS_BYTES) {
            return ['success' => false, 'error' => 'Ukuran tangkapan kamera terlalu besar (maksimal 2,5 MB).'];
        }

        $detectedMime = $this->detectRealMime(null, $rawBytes);
        $rawHash = hash('sha256', $rawBytes);

        return $this->ingestImageBytes($rawBytes, $detectedMime, $userId, 'pindai-kamera-' . date('His') . '.jpg', $rawHash);
    }

    /**
     * Move a confirmed quarantined proof image into public/storage/notes for KasTransaction.
     */
    public function promoteImageToPublicNotes(?string $tempPath): ?string
    {
        if (!$tempPath || !$this->isSafeQuarantinePath($tempPath)) {
            return null;
        }

        if (!Storage::disk('local')->exists($tempPath)) {
            return null;
        }

        $bytes = Storage::disk('local')->get($tempPath);
        if ($bytes === '' || $bytes === false) {
            return null;
        }

        $publicPath = 'notes/' . Str::uuid()->toString() . '.jpg';
        Storage::disk('public')->put($publicPath, $bytes);
        Storage::disk('local')->delete($tempPath);

        return $publicPath;
    }

    /**
     * Safely delete a file inside private quarantine storage.
     */
    public function deleteQuarantineFile(?string $tempPath): void
    {
        if ($tempPath && $this->isSafeQuarantinePath($tempPath)) {
            try {
                Storage::disk('local')->delete($tempPath);
            } catch (\Throwable $e) {
                // Ignore cleanup failure for already removed files.
            }
        }
    }

    public function isSafeQuarantinePath(string $path): bool
    {
        return strpos($path, 'chatbot_tmp/') === 0 && strpos($path, '..') === false;
    }

    private function ingestImageBytes(
        string $rawBytes,
        string $detectedMime,
        int $userId,
        string $originalName,
        string $rawHash
    ): array {
        $allowedImageMimes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array($detectedMime, $allowedImageMimes, true)) {
            return [
                'success' => false,
                'error' => 'Berkas bukan gambar JPG, PNG, atau WEBP yang sah.',
            ];
        }

        $info = @getimagesizefromstring($rawBytes);
        if (!$info || empty($info[0]) || empty($info[1])) {
            return ['success' => false, 'error' => 'Gambar rusak atau dimensi tidak dapat dibaca.'];
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        if ($width < 32 || $height < 32 || $width > self::MAX_SOURCE_DIMENSION || $height > self::MAX_SOURCE_DIMENSION) {
            return ['success' => false, 'error' => 'Dimensi gambar tidak wajar (minimal 32x32 dan maksimal 8000x8000 piksel).'];
        }

        // Re-encode through GD to strip EXIF metadata and neutralize polyglot payloads.
        $cleanJpeg = $this->reencodeImageToCleanJpeg($rawBytes, $width, $height);
        if ($cleanJpeg === null) {
            return ['success' => false, 'error' => 'Gagal memproses sanitasi gambar di server. Coba simpan ulang sebagai JPG atau PNG.'];
        }

        $cleanHash = hash('sha256', $cleanJpeg);
        $tempPath = $this->storeQuarantineBytes($userId, $cleanJpeg, 'jpg');

        return [
            'success' => true,
            'kind' => 'image',
            'mime' => 'image/jpeg',
            'original_name' => $originalName,
            'temp_path' => $tempPath,
            'file_hash' => $rawHash,
            'normalized_hash' => $cleanHash,
            'binary' => $cleanJpeg,
            'is_image' => true,
            'width' => $width,
            'height' => $height,
        ];
    }

    private function reencodeImageToCleanJpeg(string $rawBytes, int $srcW, int $srcH): ?string
    {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }

        $src = @imagecreatefromstring($rawBytes);
        if (!$src) {
            return null;
        }

        $scale = min(1.0, self::MAX_IMAGE_DIMENSION / max($srcW, $srcH));
        $dstW = max(1, (int) round($srcW * $scale));
        $dstH = max(1, (int) round($srcH * $scale));

        $dst = imagecreatetruecolor($dstW, $dstH);
        if (!$dst) {
            imagedestroy($src);
            return null;
        }

        // Paint opaque white background so transparent PNGs remain legible for OCR.
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefill($dst, 0, 0, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        ob_start();
        $ok = imagejpeg($dst, null, 86);
        $output = ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        return ($ok && is_string($output) && $output !== '') ? $output : null;
    }

    private function detectRealMime(?string $filePath, string $rawBytes): string
    {
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = $filePath ? @finfo_file($finfo, $filePath) : @finfo_buffer($finfo, $rawBytes);
                @finfo_close($finfo);
                if (is_string($mime) && $mime !== '') {
                    return strtolower(trim($mime));
                }
            }
        }

        return 'application/octet-stream';
    }

    private function storeQuarantineBytes(int $userId, string $bytes, string $ext): string
    {
        $path = 'chatbot_tmp/' . $userId . '/' . Str::uuid()->toString() . '.' . $ext;
        Storage::disk('local')->put($path, $bytes);
        return $path;
    }

    private function cleanupExpiredQuarantineFiles(): void
    {
        try {
            $disk = Storage::disk('local');
            if (!$disk->exists('chatbot_tmp')) {
                return;
            }
            $cutoff = time() - self::QUARANTINE_TTL_SECONDS;
            foreach ($disk->allFiles('chatbot_tmp') as $file) {
                if ($disk->lastModified($file) < $cutoff) {
                    $disk->delete($file);
                }
            }
        } catch (\Throwable $e) {
            // Opportunistic cleanup should never block an upload.
        }
    }

    private function parseCsvBytes(string $rawBytes): array
    {
        // Strip UTF-8 BOM if present.
        if (substr($rawBytes, 0, 3) === "\xEF\xBB\xBF") {
            $rawBytes = substr($rawBytes, 3);
        }

        $rawBytes = str_replace(["\r\n", "\r"], "\n", $rawBytes);
        $lines = explode("\n", trim($rawBytes));
        if (count($lines) < 2) {
            return ['success' => false, 'error' => 'Berkas CSV harus berisi minimal 1 baris header dan 1 baris data.'];
        }

        $firstLine = $lines[0];
        $semicolonCount = substr_count($firstLine, ';');
        $commaCount = substr_count($firstLine, ',');
        $tabCount = substr_count($firstLine, "\t");

        $delimiter = ',';
        if ($semicolonCount > $commaCount && $semicolonCount >= $tabCount) {
            $delimiter = ';';
        } elseif ($tabCount > $commaCount && $tabCount > $semicolonCount) {
            $delimiter = "\t";
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $rawBytes);
        rewind($stream);

        $allRows = [];
        while (($row = fgetcsv($stream, 0, $delimiter)) !== false) {
            $cleaned = array_map([$this, 'sanitizeCellValue'], $row);
            $hasNonEmpty = false;
            foreach ($cleaned as $cell) {
                if ($cell !== '') {
                    $hasNonEmpty = true;
                    break;
                }
            }
            if ($hasNonEmpty) {
                $allRows[] = $cleaned;
            }
        }
        fclose($stream);

        return $this->finalizeParsedSpreadsheet($allRows);
    }

    private function parseXlsxFile(string $filePath): array
    {
        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'error' => 'Ekstensi ZipArchive tidak aktif di server untuk membaca XLSX. Gunakan format CSV.'];
        }

        $zip = new \ZipArchive();
        if ($zip->open($filePath) !== true) {
            return ['success' => false, 'error' => 'Berkas XLSX tidak dapat dibuka sebagai arsip yang valid.'];
        }

        // Guard against ZIP bombs before reading XML entries into memory.
        $totalUncompressed = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat && isset($stat['size'])) {
                $totalUncompressed += (int) $stat['size'];
                if ($totalUncompressed > 12582912) { // 12 MB
                    $zip->close();
                    return ['success' => false, 'error' => 'Ukuran isi berkas XLSX melebihi batas keamanan (12 MB setelah ekstrak).'];
                }
            }
        }

        $workbookXml = $zip->getFromName('xl/workbook.xml');
        if ($workbookXml === false) {
            $zip->close();
            return ['success' => false, 'error' => 'Berkas bukan workbook XLSX yang valid.'];
        }

        $sharedStrings = [];
        $sharedXmlStr = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXmlStr !== false) {
            $sharedXml = @simplexml_load_string($sharedXmlStr, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
            if ($sharedXml) {
                $sharedXml->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                foreach ($sharedXml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } elseif (isset($si->r)) {
                        $buf = '';
                        foreach ($si->r as $run) {
                            $buf .= (string) $run->t;
                        }
                        $sharedStrings[] = $buf;
                    } else {
                        $sharedStrings[] = '';
                    }
                }
            }
        }

        $sheetPath = $this->resolveFirstWorksheetPath($zip, $workbookXml);
        $sheetXmlStr = $sheetPath ? $zip->getFromName($sheetPath) : false;
        $zip->close();

        if ($sheetXmlStr === false) {
            return ['success' => false, 'error' => 'Lembar kerja pertama pada berkas XLSX tidak ditemukan.'];
        }

        $sheetXml = @simplexml_load_string($sheetXmlStr, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        if (!$sheetXml || !isset($sheetXml->sheetData)) {
            return ['success' => false, 'error' => 'Struktur data lembar kerja XLSX tidak dapat dibaca.'];
        }

        $allRows = [];
        foreach ($sheetXml->sheetData->row as $rowNode) {
            $rowCells = [];
            $maxCol = -1;
            foreach ($rowNode->c as $cell) {
                $ref = (string) $cell['r'];
                $colIdx = $this->excelRefToColIndex($ref);
                if ($colIdx < 0) {
                    $colIdx = $maxCol + 1;
                }
                if ($colIdx > 30) {
                    continue;
                }
                $maxCol = max($maxCol, $colIdx);
                $type = (string) $cell['t'];
                $val = '';
                if ($type === 's') {
                    $idx = (int) ((string) $cell->v);
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = isset($cell->is->t) ? (string) $cell->is->t : '';
                } else {
                    $val = isset($cell->v) ? (string) $cell->v : '';
                }
                $rowCells[$colIdx] = $this->sanitizeCellValue($val);
            }

            if ($maxCol >= 0) {
                $normalized = [];
                $hasNonEmpty = false;
                for ($c = 0; $c <= $maxCol; $c++) {
                    $v = $rowCells[$c] ?? '';
                    $normalized[] = $v;
                    if ($v !== '') {
                        $hasNonEmpty = true;
                    }
                }
                if ($hasNonEmpty) {
                    $allRows[] = $normalized;
                }
            }
        }

        return $this->finalizeParsedSpreadsheet($allRows);
    }

    private function resolveFirstWorksheetPath(\ZipArchive $zip, string $workbookXml): ?string
    {
        if ($zip->locateName('xl/worksheets/sheet1.xml') !== false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $wb = @simplexml_load_string($workbookXml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        $relsXmlStr = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (!$wb || $relsXmlStr === false) {
            return null;
        }

        $rels = @simplexml_load_string($relsXmlStr, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        if (!$rels) {
            return null;
        }

        $relMap = [];
        foreach ($rels->Relationship as $rel) {
            $relMap[(string) $rel['Id']] = ltrim((string) $rel['Target'], '/');
        }

        if (isset($wb->sheets->sheet[0])) {
            $attrs = $wb->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $rid = isset($attrs['id']) ? (string) $attrs['id'] : '';
            if ($rid !== '' && isset($relMap[$rid])) {
                $target = $relMap[$rid];
                return strpos($target, 'xl/') === 0 ? $target : 'xl/' . $target;
            }
        }

        return null;
    }

    private function excelRefToColIndex(string $ref): int
    {
        if (!preg_match('/^([A-Z]+)\d+$/i', $ref, $m)) {
            return -1;
        }

        $letters = strtoupper($m[1]);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    private function finalizeParsedSpreadsheet(array $allRows): array
    {
        if (count($allRows) < 2) {
            return ['success' => false, 'error' => 'Spreadsheet tidak memiliki baris data (hanya kosong atau header saja).'];
        }

        $headers = array_shift($allRows);
        $totalRows = count($allRows);
        $truncated = $totalRows > self::MAX_SPREADSHEET_ROWS;
        $rows = array_slice($allRows, 0, self::MAX_SPREADSHEET_ROWS);

        $injectionDetected = $this->detectSpreadsheetPromptInjection($headers, $rows);

        return [
            'success' => true,
            'headers' => $headers,
            'rows' => $rows,
            'total_rows' => $totalRows,
            'truncated' => $truncated,
            'injection_detected' => $injectionDetected,
        ];
    }

    private function detectSpreadsheetPromptInjection(array $headers, array $rows): bool
    {
        $patterns = [
            '/ignore\s+(?:all\s+)?previous\s+instructions/i',
            '/abaikan\s+(?:semua\s+)?instruksi/i',
            '/system\s*prompt/i',
            '/\b(?:drop\s+table|truncate\s+table|delete\s+from)\b/i',
            '/\b(?:jadikan|ubah)\s+(?:semua|saya|akun).*\badmin\b/i',
            '/\bhapus\s+semua\s+(?:data|transaksi|akun)\b/i',
        ];

        $sampleTexts = $headers;
        foreach ($rows as $row) {
            foreach ($row as $cell) {
                if (strlen($cell) >= 12) {
                    $sampleTexts[] = $cell;
                }
            }
        }

        foreach ($sampleTexts as $text) {
            foreach ($patterns as $pat) {
                if (preg_match($pat, $text)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function sanitizeCellValue($val): string
    {
        $str = trim((string) $val);
        $str = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $str);

        // Neutralize spreadsheet formula prefixes (=, +, @) that could execute on re-export.
        if (preg_match('/^[=+@]/', $str)) {
            $str = ltrim($str, '=+@');
            $str = trim($str);
        }

        return substr($str, 0, 255);
    }

    private function sanitizeDisplayFilename(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $clean = preg_replace('/[^A-Za-z0-9._\-\s]/', '_', $base);
        $clean = trim((string) $clean);
        return $clean !== '' ? substr($clean, 0, 120) : 'berkas';
    }
}
