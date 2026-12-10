<?php
// backend/helpers/storage_service.php - Storage abstraction, strict file validation, malware scanner hook, and access control

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

interface FileStorageDriver
{
    public function getDriverName(): string;

    public function putFile(string $storageKey, string $sourceTmpPath, bool $isUploadedFile = false): bool;

    public function putContents(string $storageKey, string $bytes): bool;

    public function exists(string $storageKey): bool;

    public function readContents(string $storageKey): string;

    public function streamToOutput(string $storageKey): void;

    public function delete(string $storageKey): bool;
}

class LocalPrivateStorageDriver implements FileStorageDriver
{
    private string $rootDir;

    public function __construct(?string $rootDir = null)
    {
        $configured = trim((string)($rootDir ?? envValue('SAFESPHERE_STORAGE_DIR', '')));
        if ($configured !== '') {
            $this->rootDir = rtrim($configured, "/\\");
        } else {
            // Strictly outside public web roots (`backend/`, `client/public/`, `dist/public/`)
            $this->rootDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'private_storage';
        }
        $this->ensureRootInitialized();
    }

    public function getDriverName(): string
    {
        return 'local_private';
    }

    public function getRootDir(): string
    {
        return $this->rootDir;
    }

    private function ensureRootInitialized(): void
    {
        if (!is_dir($this->rootDir)) {
            if (!@mkdir($this->rootDir, 0750, true) && !is_dir($this->rootDir)) {
                throw new RuntimeException('Failed to initialize private storage directory.');
            }
        }
        $htaccess = $this->rootDir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents(
                $htaccess,
                "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n"
            );
        }
        $guardHtml = $this->rootDir . DIRECTORY_SEPARATOR . 'index.html';
        if (!is_file($guardHtml)) {
            @file_put_contents($guardHtml, '');
        }
    }

    private function resolveSafePath(string $storageKey): string
    {
        $clean = ltrim(str_replace('\\', '/', trim($storageKey)), '/');
        if ($clean === '' || str_contains($clean, '..') || !preg_match('/^[A-Za-z0-9_\/-]+\.[a-z0-9]{1,10}$/', $clean)) {
            throw new InvalidArgumentException('Invalid storage key.');
        }

        $rootReal = realpath($this->rootDir);
        if ($rootReal === false) {
            throw new RuntimeException('Private storage root unavailable.');
        }

        $targetPath = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        $parentDir = dirname($targetPath);
        if (!is_dir($parentDir)) {
            if (!@mkdir($parentDir, 0750, true) && !is_dir($parentDir)) {
                throw new RuntimeException('Unable to create storage bucket directory.');
            }
        }

        $parentReal = realpath($parentDir);
        if ($parentReal === false || !str_starts_with($parentReal, $rootReal)) {
            throw new RuntimeException('Resolved storage path escaped private storage root.');
        }

        return $parentReal . DIRECTORY_SEPARATOR . basename($targetPath);
    }

    public function putFile(string $storageKey, string $sourceTmpPath, bool $isUploadedFile = false): bool
    {
        if (!is_file($sourceTmpPath) || !is_readable($sourceTmpPath)) {
            return false;
        }
        $dest = $this->resolveSafePath($storageKey);
        if ($isUploadedFile && is_uploaded_file($sourceTmpPath)) {
            if (@move_uploaded_file($sourceTmpPath, $dest)) {
                @chmod($dest, 0640);
                return true;
            }
        }
        if (@copy($sourceTmpPath, $dest)) {
            @chmod($dest, 0640);
            return true;
        }
        return false;
    }

    public function putContents(string $storageKey, string $bytes): bool
    {
        $dest = $this->resolveSafePath($storageKey);
        if (@file_put_contents($dest, $bytes, LOCK_EX) !== false) {
            @chmod($dest, 0640);
            return true;
        }
        return false;
    }

    public function exists(string $storageKey): bool
    {
        try {
            $path = $this->resolveSafePath($storageKey);
            return is_file($path) && is_readable($path);
        } catch (Throwable $e) {
            return false;
        }
    }

    public function readContents(string $storageKey): string
    {
        $path = $this->resolveSafePath($storageKey);
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Stored file object not found.');
        }
        $data = file_get_contents($path);
        if ($data === false) {
            throw new RuntimeException('Failed reading stored file object.');
        }
        return $data;
    }

    public function streamToOutput(string $storageKey): void
    {
        $path = $this->resolveSafePath($storageKey);
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Stored file object not found.');
        }
        $fp = fopen($path, 'rb');
        if ($fp === false) {
            throw new RuntimeException('Unable to open stored file stream.');
        }
        try {
            while (!feof($fp)) {
                $chunk = fread($fp, 8192);
                if ($chunk === false) {
                    break;
                }
                echo $chunk;
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            }
        } finally {
            fclose($fp);
        }
    }

    public function delete(string $storageKey): bool
    {
        try {
            $path = $this->resolveSafePath($storageKey);
            if (!is_file($path)) {
                return true;
            }
            return @unlink($path);
        } catch (Throwable $e) {
            return false;
        }
    }
}

class ObjectStorageDriverStub implements FileStorageDriver
{
    public function getDriverName(): string
    {
        return 'object_storage_unconfigured';
    }

    private function fail(): never
    {
        throw new RuntimeException('Object storage adapter is not configured in this environment.');
    }

    public function putFile(string $storageKey, string $sourceTmpPath, bool $isUploadedFile = false): bool { $this->fail(); }
    public function putContents(string $storageKey, string $bytes): bool { $this->fail(); }
    public function exists(string $storageKey): bool { return false; }
    public function readContents(string $storageKey): string { $this->fail(); }
    public function streamToOutput(string $storageKey): void { $this->fail(); }
    public function delete(string $storageKey): bool { return false; }
}

function getFileStorageDriver(): FileStorageDriver
{
    static $driver = null;
    if ($driver instanceof FileStorageDriver) {
        return $driver;
    }
    $mode = strtolower(trim((string)envValue('SAFESPHERE_STORAGE_DRIVER', 'local_private')));
    if ($mode === 'object' || $mode === 's3') {
        $driver = new ObjectStorageDriverStub();
    } else {
        $driver = new LocalPrivateStorageDriver();
    }
    return $driver;
}

interface MalwareScannerInterface
{
    /**
     * @return array{configured:bool,status:string,scanner:string,detail:string}
     */
    public function scanFile(string $localPath, string $detectedMime): array;
}

class UnconfiguredMalwareScanner implements MalwareScannerInterface
{
    public function scanFile(string $localPath, string $detectedMime): array
    {
        return [
            'configured' => false,
            'status' => 'not_scanned',
            'scanner' => 'none',
            'detail' => 'No malware scanner is configured; file was stored without antivirus scanning.',
        ];
    }
}

class CallableMalwareScanner implements MalwareScannerInterface
{
    /** @var callable */
    private $fn;

    public function __construct(callable $fn)
    {
        $this->fn = $fn;
    }

    public function scanFile(string $localPath, string $detectedMime): array
    {
        return ($this->fn)($localPath, $detectedMime);
    }
}

function getMalwareScanner(?MalwareScannerInterface $override = null): MalwareScannerInterface
{
    if ($override instanceof MalwareScannerInterface) {
        return $override;
    }
    return new UnconfiguredMalwareScanner();
}

function getMaxUploadBytes(): int
{
    $configured = envInt('SAFESPHERE_MAX_UPLOAD_BYTES', 10 * 1024 * 1024);
    return max(1024, min(50 * 1024 * 1024, $configured));
}

function sanitizeDisplayFilename(string $rawName): string
{
    // Strip path separators & control characters; never trust caller paths
    $base = str_replace(['\\', '/'], '_', $rawName);
    $base = preg_replace('/[\x00-\x1F\x7F]+/', '', $base) ?: 'file';
    $base = trim($base, ". \t\n\r");
    if ($base === '') {
        $base = 'attachment';
    }
    if (strlen($base) > 180) {
        $ext = pathinfo($base, PATHINFO_EXTENSION);
        $stem = pathinfo($base, PATHINFO_FILENAME);
        $base = substr($stem, 0, 160) . ($ext !== '' ? '.' . substr($ext, 0, 12) : '');
    }
    return $base;
}

function formatByteSizeLabel(int $bytes): string
{
    if ($bytes < 1024) {
        return max(1, $bytes) . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return max(1, (int)round($bytes / 1024)) . ' KB';
    }
    return number_format($bytes / (1024 * 1024), 1) . ' MB';
}

function getAllowedUploadSpec(): array
{
    return [
        'pdf' => [
            'mimes' => ['application/pdf'],
            'fileType' => 'pdf',
            'verifyImage' => false,
            'verifyZipEntry' => null,
        ],
        'png' => [
            'mimes' => ['image/png'],
            'fileType' => 'image',
            'verifyImage' => true,
            'verifyZipEntry' => null,
        ],
        'jpg' => [
            'mimes' => ['image/jpeg'],
            'fileType' => 'image',
            'verifyImage' => true,
            'verifyZipEntry' => null,
        ],
        'jpeg' => [
            'mimes' => ['image/jpeg'],
            'fileType' => 'image',
            'verifyImage' => true,
            'verifyZipEntry' => null,
        ],
        'webp' => [
            'mimes' => ['image/webp'],
            'fileType' => 'image',
            'verifyImage' => true,
            'verifyZipEntry' => null,
        ],
        'gif' => [
            'mimes' => ['image/gif'],
            'fileType' => 'image',
            'verifyImage' => true,
            'verifyZipEntry' => null,
        ],
        'txt' => [
            'mimes' => ['text/plain'],
            'fileType' => 'doc',
            'verifyImage' => false,
            'verifyZipEntry' => null,
        ],
        'md' => [
            'mimes' => ['text/plain', 'text/markdown'],
            'fileType' => 'doc',
            'verifyImage' => false,
            'verifyZipEntry' => null,
        ],
        'doc' => [
            'mimes' => ['application/msword', 'application/vnd.ms-office', 'application/CDFV2'],
            'fileType' => 'doc',
            'verifyImage' => false,
            'verifyZipEntry' => null,
        ],
        'docx' => [
            'mimes' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'fileType' => 'doc',
            'verifyImage' => false,
            'verifyZipEntry' => 'word/document.xml',
        ],
        'ppt' => [
            'mimes' => ['application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/CDFV2'],
            'fileType' => 'ppt',
            'verifyImage' => false,
            'verifyZipEntry' => null,
        ],
        'pptx' => [
            'mimes' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
            'fileType' => 'ppt',
            'verifyImage' => false,
            'verifyZipEntry' => 'ppt/presentation.xml',
        ],
    ];
}

/**
 * Validate uploaded temp file via size limits, extension allowlist, finfo server-side MIME sniffing,
 * image/OOXML structure checks, malware scanner adapter hook, and private storage persistence.
 *
 * @return array<string, mixed>
 */
function inspectAndStoreFileUpload(
    string $tmpPath,
    string $clientFilename,
    bool $isUploadedFile = false,
    ?FileStorageDriver $driver = null,
    ?MalwareScannerInterface $scanner = null
): array {
    if (!is_file($tmpPath) || !is_readable($tmpPath)) {
        sendError('Uploaded file could not be read.', 400, 'UPLOAD_READ_ERROR');
    }

    $sizeBytes = filesize($tmpPath);
    if ($sizeBytes === false || $sizeBytes <= 0) {
        sendError('Uploaded file is empty.', 400, 'EMPTY_FILE');
    }

    $maxBytes = getMaxUploadBytes();
    if ($sizeBytes > $maxBytes) {
        $maxMb = number_format($maxBytes / (1024 * 1024), 1);
        sendError("File exceeds the maximum allowed size limit of {$maxMb} MB.", 413, 'FILE_TOO_LARGE');
    }

    $safeDisplayName = sanitizeDisplayFilename($clientFilename);
    $ext = strtolower(pathinfo($safeDisplayName, PATHINFO_EXTENSION));
    $allowSpec = getAllowedUploadSpec();
    if ($ext === '' || !isset($allowSpec[$ext])) {
        sendError(
            'Unsupported file extension. Allowed types: PDF, PNG, JPG, WEBP, GIF, TXT, MD, DOC, DOCX, PPT, PPTX.',
            400,
            'UNSUPPORTED_FILE_TYPE'
        );
    }

    $spec = $allowSpec[$ext];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = (string)($finfo->file($tmpPath) ?: '');
    if ($detectedMime === '' || !in_array($detectedMime, $spec['mimes'], true)) {
        sendError(
            'File content does not match an allowed safe format for its extension.',
            400,
            'MIME_TYPE_MISMATCH'
        );
    }

    if (!empty($spec['verifyImage'])) {
        $imgInfo = @getimagesize($tmpPath);
        if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
            sendError('Invalid or corrupted image file.', 400, 'INVALID_IMAGE_FILE');
        }
    }

    if (!empty($spec['verifyZipEntry'])) {
        if (!class_exists('ZipArchive')) {
            sendError('Office archive validation is unavailable.', 500, 'INTERNAL_ERROR');
        }
        $zip = new ZipArchive();
        if ($zip->open($tmpPath) !== true) {
            sendError('Invalid document archive structure.', 400, 'INVALID_DOCUMENT_ARCHIVE');
        }
        $hasTypes = $zip->locateName('[Content_Types].xml') !== false;
        $hasMain = $zip->locateName((string)$spec['verifyZipEntry']) !== false;
        $zip->close();
        if (!$hasTypes || !$hasMain) {
            sendError('File content does not match a valid Office document structure.', 400, 'INVALID_DOCUMENT_ARCHIVE');
        }
        // Store canonical Office MIME regardless of generic application/zip
        $detectedMime = $spec['mimes'][0];
    }

    $scannerImpl = getMalwareScanner($scanner);
    $scanResult = $scannerImpl->scanFile($tmpPath, $detectedMime);
    $rawScanStatus = (string)($scanResult['status'] ?? 'not_scanned');
    if ($rawScanStatus === 'infected') {
        sendError('File blocked: security scanner flagged suspicious content.', 422, 'FILE_QUARANTINED');
    }
    $scanStatus = in_array($rawScanStatus, ['not_scanned', 'clean', 'quarantined', 'error'], true)
        ? $rawScanStatus
        : 'not_scanned';
    $scanProvider = !empty($scanResult['configured']) ? substr((string)($scanResult['scanner'] ?? 'configured'), 0, 64) : null;
    $scannedAt = !empty($scanResult['configured']) ? date('Y-m-d H:i:s') : null;

    $sha256 = hash_file('sha256', $tmpPath) ?: null;
    $storageKey = date('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . $ext;

    $storageDriver = $driver ?? getFileStorageDriver();
    $stored = $storageDriver->putFile($storageKey, $tmpPath, $isUploadedFile);
    if (!$stored) {
        sendError('Failed to persist uploaded file in private storage.', 500, 'STORAGE_WRITE_FAILED');
    }

    return [
        'originalName' => $safeDisplayName,
        'storedExtension' => $ext,
        'mimeType' => $detectedMime,
        'fileType' => $spec['fileType'],
        'sizeBytes' => (int)$sizeBytes,
        'sizeLabel' => formatByteSizeLabel((int)$sizeBytes),
        'sha256Checksum' => $sha256,
        'storageKey' => $storageKey,
        'storageDriver' => $storageDriver->getDriverName(),
        'scanStatus' => $scanStatus,
        'scanProvider' => $scanProvider,
        'scannedAt' => $scannedAt,
        'scanConfigured' => !empty($scanResult['configured']),
    ];
}

/**
 * Authorize whether an authenticated user may access/download a stored file row.
 *
 * @return array{allowed:bool,status:int,code:string,reason:string}
 */
function canUserAccessFile(PDO $pdo, array $authUser, array $fileRow): array
{
    $viewerId = (string)$authUser['id'];
    $viewerRole = (string)($authUser['role'] ?? '');
    $ownerId = (string)$fileRow['owner_id'];

    if (($fileRow['status'] ?? 'active') === 'quarantined' || ($fileRow['scan_status'] ?? 'not_scanned') === 'quarantined') {
        return [
            'allowed' => false,
            'status' => 403,
            'code' => 'FILE_QUARANTINED',
            'reason' => 'This file has been quarantined and cannot be downloaded.',
        ];
    }

    if (($fileRow['status'] ?? 'active') !== 'active' || !empty($fileRow['deleted_at'])) {
        return [
            'allowed' => false,
            'status' => 404,
            'code' => 'NOT_FOUND',
            'reason' => 'File not found or has been deleted.',
        ];
    }

    if ($ownerId === $viewerId) {
        return [
            'allowed' => true,
            'status' => 200,
            'code' => 'OK',
            'reason' => 'Owner access.',
        ];
    }

    if (isUserBlocked($pdo, $viewerId, $ownerId)) {
        return [
            'allowed' => false,
            'status' => 403,
            'code' => 'USER_BLOCKED',
            'reason' => 'Forbidden: You cannot access files owned by a blocked user.',
        ];
    }

    $sourceContext = (string)($fileRow['source_context'] ?? 'vault');
    $visibility = (string)($fileRow['visibility'] ?? 'private');

    // Preserve Phase 2 private messaging confidentiality boundary from arbitrary guardian inspection
    if ($viewerRole === 'guardian' && $sourceContext === 'chat') {
        return [
            'allowed' => false,
            'status' => 403,
            'code' => 'FORBIDDEN_FILE_ACCESS',
            'reason' => 'Forbidden: Private direct-message attachments are restricted to chat participants.',
        ];
    }

    // Explicit permission grant check
    $permStmt = $pdo->prepare("
        SELECT `permission`
        FROM `file_access_permissions`
        WHERE `file_id` = ?
          AND `revoked_at` IS NULL
          AND (`expires_at` IS NULL OR `expires_at` > NOW())
          AND (`grantee_user_id` = ? OR (`grantee_user_id` IS NULL AND `grantee_role` = ?))
        LIMIT 1
    ");
    $permStmt->execute([$fileRow['id'], $viewerId, $viewerRole]);
    $hasExplicitGrant = (bool)$permStmt->fetchColumn();

    if ($hasExplicitGrant) {
        if ($viewerRole === 'child' && $sourceContext === 'chat' && isContactRestricted($pdo, $viewerId, $ownerId)) {
            return [
                'allowed' => false,
                'status' => 403,
                'code' => 'CONTACT_RESTRICTED',
                'reason' => 'Forbidden: Contact restriction prevents accessing this shared file.',
            ];
        }
        return [
            'allowed' => true,
            'status' => 200,
            'code' => 'OK',
            'reason' => 'Explicit file access grant.',
        ];
    }

    if ($viewerRole === 'child') {
        if ($visibility === 'circle') {
            return [
                'allowed' => true,
                'status' => 200,
                'code' => 'OK',
                'reason' => 'Circle-shared child file.',
            ];
        }
        if ($visibility === 'shared_friends') {
            if (areUsersFriends($pdo, $viewerId, $ownerId) && !isContactRestricted($pdo, $viewerId, $ownerId)) {
                return [
                    'allowed' => true,
                    'status' => 200,
                    'code' => 'OK',
                    'reason' => 'Active unrestricted friend access.',
                ];
            }
        }
    }

    return [
        'allowed' => false,
        'status' => 403,
        'code' => 'FORBIDDEN_FILE_ACCESS',
        'reason' => 'Forbidden: You do not have permission to access this file.',
    ];
}
