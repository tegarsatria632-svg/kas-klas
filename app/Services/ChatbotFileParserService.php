<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChatbotFileParserService
{
    public const MAX_UPLOAD_BYTES = 4194304; // 4 MB
    public const MAX_LENS_BYTES = 3145728; // 3 MB
    public const MAX_SPREADSHEET_ROWS = 200;
    public const MAX_SPREADSHEET_COLS = 50;
    public const MAX_IMAGE_DIMENSION = 2200;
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
                'raw_grid' => $parsed['raw_grid'],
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
            'raw_grid' => $parsed['raw_grid'],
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
            return ['success' => false, 'error' => 'Ukuran tangkapan kamera terlalu besar (maksimal 3 MB).'];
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

        $ext = strtolower(pathinfo($tempPath, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }

        $publicPath = 'notes/' . Str::uuid()->toString() . '.' . $ext;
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

        // Sanitize via GD or Imagick when available, falling back to strict binary validation.
        $sanitized = $this->sanitizeImageBytes($rawBytes, $detectedMime, $width, $height);
        if (empty($sanitized['success'])) {
            return [
                'success' => false,
                'error' => $sanitized['error'] ?? 'Gagal memproses sanitasi gambar di server. Coba simpan ulang sebagai JPG atau PNG.',
            ];
        }

        $cleanBytes = $sanitized['bytes'];
        $outMime = $sanitized['mime'];
        $outExt = $sanitized['ext'];
        $cleanHash = hash('sha256', $cleanBytes);
        $tempPath = $this->storeQuarantineBytes($userId, $cleanBytes, $outExt);

        return [
            'success' => true,
            'kind' => 'image',
            'mime' => $outMime,
            'original_name' => $originalName,
            'temp_path' => $tempPath,
            'file_hash' => $rawHash,
            'normalized_hash' => $cleanHash,
            'binary' => $cleanBytes,
            'is_image' => true,
            'width' => $width,
            'height' => $height,
        ];
    }

    private function sanitizeImageBytes(string $rawBytes, string $detectedMime, int $srcW, int $srcH): array
    {
        // High-resolution phone photos need extra memory while decoding RGBA pixels.
        @ini_set('memory_limit', '256M');

        // Tier 1: PHP GD re-encode strips EXIF metadata and trailing polyglot payloads.
        if (function_exists('imagecreatetruecolor') && function_exists('imagejpeg')) {
            $gdOut = $this->reencodeWithGd($rawBytes, $detectedMime, $srcW, $srcH);
            if ($gdOut !== null) {
                return ['success' => true, 'bytes' => $gdOut, 'mime' => 'image/jpeg', 'ext' => 'jpg'];
            }
        }

        // Tier 2: Imagick re-encode if available on the host.
        if (class_exists('Imagick')) {
            try {
                $im = new \Imagick();
                $im->readImageBlob($rawBytes);
                if (method_exists($im, 'autoOrient')) {
                    $im->autoOrient();
                }
                $im->stripImage();
                if ($srcW > self::MAX_IMAGE_DIMENSION || $srcH > self::MAX_IMAGE_DIMENSION) {
                    $im->thumbnailImage(self::MAX_IMAGE_DIMENSION, self::MAX_IMAGE_DIMENSION, true);
                }
                $im->setImageFormat('jpeg');
                $im->setImageCompressionQuality(92);
                $blob = $im->getImageBlob();
                $im->clear();
                $im->destroy();
                if (is_string($blob) && $blob !== '') {
                    return ['success' => true, 'bytes' => $blob, 'mime' => 'image/jpeg', 'ext' => 'jpg'];
                }
            } catch (\Throwable $e) {
                // Fall through to strict binary validation.
            }
        }

        // Tier 3: Strict magic-byte + anti-polyglot guard when server lacks GD/Imagick.
        if (!$this->hasValidImageMagicHeader($rawBytes, $detectedMime)) {
            return ['success' => false, 'error' => 'Header biner gambar tidak cocok dengan format JPG, PNG, atau WEBP.'];
        }

        if ($this->containsEmbeddedScriptPayload($rawBytes)) {
            return ['success' => false, 'error' => 'Gambar ditolak karena terdeteksi memuat potongan kode berbahaya.'];
        }

        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];

        return [
            'success' => true,
            'bytes' => $rawBytes,
            'mime' => $detectedMime,
            'ext' => $extMap[$detectedMime] ?? 'jpg',
        ];
    }

    private function reencodeWithGd(string $rawBytes, string $detectedMime, int $srcW, int $srcH): ?string
    {
        $src = function_exists('imagecreatefromstring') ? @imagecreatefromstring($rawBytes) : false;

        if (!$src) {
            $tmpFile = @tempnam(sys_get_temp_dir(), 'kasimg_');
            if ($tmpFile !== false) {
                @file_put_contents($tmpFile, $rawBytes);
                if ($detectedMime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
                    $src = @imagecreatefromjpeg($tmpFile);
                } elseif ($detectedMime === 'image/png' && function_exists('imagecreatefrompng')) {
                    $src = @imagecreatefrompng($tmpFile);
                } elseif ($detectedMime === 'image/webp' && function_exists('imagecreatefromwebp')) {
                    $src = @imagecreatefromwebp($tmpFile);
                }
                @unlink($tmpFile);
            }
        }

        if (!$src) {
            return null;
        }

        // Apply EXIF rotation before GD strips metadata so phone portrait receipts stay upright.
        if ($detectedMime === 'image/jpeg') {
            $orientation = $this->readJpegExifOrientation($rawBytes);
            $src = $this->applyExifOrientationToGd($src, $orientation);
        }

        $actualW = imagesx($src);
        $actualH = imagesy($src);
        $scale = min(1.0, self::MAX_IMAGE_DIMENSION / max($actualW, $actualH, 1));
        $dstW = max(1, (int) round($actualW * $scale));
        $dstH = max(1, (int) round($actualH * $scale));

        $dst = @imagecreatetruecolor($dstW, $dstH);
        if (!$dst) {
            imagedestroy($src);
            return null;
        }

        // Paint opaque white background so transparent PNGs remain legible for OCR.
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefill($dst, 0, 0, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $actualW, $actualH);

        ob_start();
        $ok = imagejpeg($dst, null, 92);
        $output = ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        return ($ok && is_string($output) && $output !== '') ? $output : null;
    }

    private function readJpegExifOrientation(string $rawBytes): int
    {
        if (function_exists('exif_read_data')) {
            $stream = @fopen('php://memory', 'r+');
            if ($stream) {
                fwrite($stream, $rawBytes);
                rewind($stream);
                $exif = @exif_read_data($stream, 'IFD0', false, false);
                fclose($stream);
                if (is_array($exif) && isset($exif['Orientation'])) {
                    return (int) $exif['Orientation'];
                }
            }
        }

        // Pure-PHP JPEG APP1 EXIF orientation fallback when ext-exif is absent.
        $len = strlen($rawBytes);
        if ($len < 12 || substr($rawBytes, 0, 2) !== "\xFF\xD8") {
            return 1;
        }

        $offset = 2;
        while ($offset + 4 < $len) {
            if ($rawBytes[$offset] !== "\xFF") {
                break;
            }
            $marker = ord($rawBytes[$offset + 1]);
            if ($marker === 0xDA || $marker === 0xD9) {
                break;
            }
            $segLen = unpack('n', substr($rawBytes, $offset + 2, 2))[1];
            if ($segLen < 2 || $offset + 2 + $segLen > $len) {
                break;
            }
            if ($marker === 0xE1 && substr($rawBytes, $offset + 4, 6) === "Exif\x00\x00") {
                $tiffStart = $offset + 10;
                $endian = substr($rawBytes, $tiffStart, 2);
                $isLittle = ($endian === 'II');
                if (!$isLittle && $endian !== 'MM') {
                    return 1;
                }
                $u16 = $isLittle ? 'v' : 'n';
                $u32 = $isLittle ? 'V' : 'N';
                $ifdOffset = unpack($u32, substr($rawBytes, $tiffStart + 4, 4))[1];
                $ifdPos = $tiffStart + $ifdOffset;
                if ($ifdPos + 2 > $len) {
                    return 1;
                }
                $entries = unpack($u16, substr($rawBytes, $ifdPos, 2))[1];
                for ($i = 0; $i < $entries; $i++) {
                    $entryPos = $ifdPos + 2 + ($i * 12);
                    if ($entryPos + 12 > $len) {
                        break;
                    }
                    $tag = unpack($u16, substr($rawBytes, $entryPos, 2))[1];
                    if ($tag === 0x0112) {
                        return (int) unpack($u16, substr($rawBytes, $entryPos + 8, 2))[1];
                    }
                }
                return 1;
            }
            $offset += 2 + $segLen;
        }

        return 1;
    }

    private function applyExifOrientationToGd($img, int $orientation)
    {
        if (!function_exists('imagerotate')) {
            return $img;
        }
        $rotated = null;
        if ($orientation === 3) {
            $rotated = @imagerotate($img, 180, 0);
        } elseif ($orientation === 6) {
            $rotated = @imagerotate($img, -90, 0);
        } elseif ($orientation === 8) {
            $rotated = @imagerotate($img, 90, 0);
        }
        if ($rotated) {
            imagedestroy($img);
            return $rotated;
        }
        return $img;
    }

    private function hasValidImageMagicHeader(string $rawBytes, string $mime): bool
    {
        if ($mime === 'image/jpeg') {
            return substr($rawBytes, 0, 3) === "\xFF\xD8\xFF";
        }
        if ($mime === 'image/png') {
            return substr($rawBytes, 0, 8) === "\x89PNG\r\n\x1a\n";
        }
        if ($mime === 'image/webp') {
            return substr($rawBytes, 0, 4) === 'RIFF' && substr($rawBytes, 8, 4) === 'WEBP';
        }
        return false;
    }

    private function containsEmbeddedScriptPayload(string $rawBytes): bool
    {
        return (bool) preg_match('/<\?php|<\?=|<script\b|<\/script>/i', $rawBytes);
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

        // Inspect up to the first 5 non-empty lines so a title banner row does not break delimiter detection.
        $semicolonCount = 0;
        $commaCount = 0;
        $tabCount = 0;
        $sampled = 0;
        foreach ($lines as $ln) {
            if (trim($ln) === '') {
                continue;
            }
            $semicolonCount += substr_count($ln, ';');
            $commaCount += substr_count($ln, ',');
            $tabCount += substr_count($ln, "\t");
            $sampled++;
            if ($sampled >= 5) {
                break;
            }
        }

        $delimiter = ',';
        if ($semicolonCount > $commaCount && $semicolonCount >= $tabCount) {
            $delimiter = ';';
        } elseif ($tabCount > $commaCount && $tabCount > $semicolonCount) {
            $delimiter = "\t";
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $rawBytes);
        rewind($stream);

        $rawGrid = [];
        $nonEmptyRows = [];
        while (($row = fgetcsv($stream, 0, $delimiter)) !== false) {
            $cleaned = array_slice(array_map([$this, 'sanitizeCellValue'], $row), 0, self::MAX_SPREADSHEET_COLS);
            $hasNonEmpty = false;
            foreach ($cleaned as $cell) {
                if ($cell !== '') {
                    $hasNonEmpty = true;
                    break;
                }
            }
            if ($hasNonEmpty) {
                $rawGrid[] = $cleaned;
                $nonEmptyRows[] = $cleaned;
            } elseif (!empty($rawGrid) && !empty(end($rawGrid))) {
                // Keep a single blank divider row between stacked sub-tables.
                $rawGrid[] = [];
            }
        }
        fclose($stream);

        return $this->finalizeParsedSpreadsheet($nonEmptyRows, $rawGrid);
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

        $dateStyleIndices = $this->parseXlsxDateStyleIndices($zip);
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

        $rawGrid = [];
        $nonEmptyRows = [];
        $prevRowNum = 0;
        foreach ($sheetXml->sheetData->row as $rowNode) {
            $currRowNum = isset($rowNode['r']) ? (int) $rowNode['r'] : ($prevRowNum + 1);
            if ($prevRowNum > 0 && $currRowNum > $prevRowNum + 1 && !empty($rawGrid) && !empty(end($rawGrid))) {
                // Preserve blank divider between vertically separated tables in XLSX.
                $rawGrid[] = [];
            }

            $rowCells = [];
            $maxCol = -1;
            foreach ($rowNode->c as $cell) {
                $ref = (string) $cell['r'];
                $colIdx = $this->excelRefToColIndex($ref);
                if ($colIdx < 0) {
                    $colIdx = $maxCol + 1;
                }
                if ($colIdx >= self::MAX_SPREADSHEET_COLS) {
                    continue;
                }
                $maxCol = max($maxCol, $colIdx);
                $type = (string) $cell['t'];
                $styleIdx = isset($cell['s']) ? (int) $cell['s'] : -1;
                $val = '';
                if ($type === 's') {
                    $idx = (int) ((string) $cell->v);
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    if (isset($cell->is->t)) {
                        $val = (string) $cell->is->t;
                    } elseif (isset($cell->is->r)) {
                        $buf = '';
                        foreach ($cell->is->r as $run) {
                            $buf .= (string) $run->t;
                        }
                        $val = $buf;
                    }
                } elseif ($type === 'e') {
                    // Formula error cell (#REF!, #DIV/0!, etc.)
                    $val = '';
                } else {
                    $val = isset($cell->v) ? (string) $cell->v : '';
                    if (($type === '' || $type === 'n') && $styleIdx >= 0 && !empty($dateStyleIndices[$styleIdx]) && is_numeric($val)) {
                        $serial = (float) $val;
                        if ($serial >= 25569 && $serial <= 73050) {
                            $val = $this->excelSerialToIsoDate($serial);
                        }
                    }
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
                    $rawGrid[] = $normalized;
                    $nonEmptyRows[] = $normalized;
                } elseif (!empty($rawGrid) && !empty(end($rawGrid))) {
                    $rawGrid[] = [];
                }
            }
            $prevRowNum = $currRowNum;
        }

        return $this->finalizeParsedSpreadsheet($nonEmptyRows, $rawGrid);
    }

    /**
     * Read xl/styles.xml so Excel numeric date serials formatted as dates decode to YYYY-MM-DD.
     */
    private function parseXlsxDateStyleIndices(\ZipArchive $zip): array
    {
        $stylesStr = $zip->getFromName('xl/styles.xml');
        if ($stylesStr === false) {
            return [];
        }

        $xml = @simplexml_load_string($stylesStr, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        if (!$xml) {
            return [];
        }

        $customFormats = [];
        if (isset($xml->numFmts->numFmt)) {
            foreach ($xml->numFmts->numFmt as $nf) {
                $id = (int) $nf['numFmtId'];
                $code = (string) $nf['formatCode'];
                $customFormats[$id] = $code;
            }
        }

        $builtInDateIds = [14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47];
        $dateStyleMap = [];
        if (isset($xml->cellXfs->xf)) {
            $idx = 0;
            foreach ($xml->cellXfs->xf as $xf) {
                $numFmtId = (int) $xf['numFmtId'];
                $isDate = in_array($numFmtId, $builtInDateIds, true);
                if (!$isDate && isset($customFormats[$numFmtId])) {
                    $isDate = $this->isExcelDateFormatCode($customFormats[$numFmtId]);
                }
                if ($isDate) {
                    $dateStyleMap[$idx] = true;
                }
                $idx++;
            }
        }

        return $dateStyleMap;
    }

    private function isExcelDateFormatCode(string $code): bool
    {
        // Strip quoted literal text and bracket modifiers like [Red] or [$Rp-421].
        $clean = preg_replace('/"[^"]*"/', '', $code);
        $clean = preg_replace('/\[[^\]]*\]/', '', (string) $clean);
        $clean = strtolower((string) $clean);
        // Must contain year/day/month tokens and not purely numeric/currency patterns.
        return (bool) preg_match('/(?:yy|dd|mmm|d[\/\-\s]m|m[\/\-\s]d|y[\/\-\s]m)/i', $clean);
    }

    private function excelSerialToIsoDate(float $serial): string
    {
        $days = (int) floor($serial);
        $ts = gmmktime(0, 0, 0, 12, 30, 1899) + ($days * 86400);
        return gmdate('Y-m-d', $ts);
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

    private function finalizeParsedSpreadsheet(array $nonEmptyRows, array $rawGrid = []): array
    {
        if (count($nonEmptyRows) < 2) {
            return ['success' => false, 'error' => 'Spreadsheet tidak memiliki baris data (hanya kosong atau header saja).'];
        }

        $grid = !empty($rawGrid) ? $rawGrid : $nonEmptyRows;
        $headers = array_shift($nonEmptyRows);
        $totalRows = count($nonEmptyRows);
        $truncated = $totalRows > self::MAX_SPREADSHEET_ROWS;
        $rows = array_slice($nonEmptyRows, 0, self::MAX_SPREADSHEET_ROWS);
        $cappedGrid = array_slice($grid, 0, self::MAX_SPREADSHEET_ROWS + 20);

        $injectionDetected = $this->detectSpreadsheetPromptInjection($headers, $rows);

        return [
            'success' => true,
            'headers' => $headers,
            'rows' => $rows,
            'raw_grid' => $cappedGrid,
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
