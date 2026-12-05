<?php

/**
 * Tester sederhana API Kostantinopel: GET -> POST -> GET -> DELETE -> GET.
 *
 * Cara jalankan (server harus sudah aktif di http://127.0.0.1:8000):
 *   .\.tools\php\php.exe scripts\api-task.php
 *
 * Opsional lewat environment variable / argumen pertama:
 *   KOST_API_URL   default http://127.0.0.1:8000/api/v1
 *   KOST_EMAIL     default admin@kostantinopel.id
 *   KOST_PASSWORD  default admin123
 *
 * Contoh:
 *   $env:KOST_API_URL = 'http://127.0.0.1:8000/api/v1'
 *   .\.tools\php\php.exe scripts\api-task.php
 */

declare(strict_types=1);

$baseUrl = rtrim((string) (getenv('KOST_API_URL') ?: ($argv[1] ?? 'http://127.0.0.1:8000/api/v1')), '/');
$email = (string) (getenv('KOST_EMAIL') ?: 'admin@kostantinopel.id');
$password = (string) (getenv('KOST_PASSWORD') ?: 'admin123');

/**
 * Kirim satu request API dan kembalikan status + body JSON.
 *
 * @param array<string, mixed>|null $payload
 * @return array{status: int, body: array<string, mixed>|null}
 */
function apiRequest(string $baseUrl, string $method, string $path, ?array $payload = null, ?string $token = null): array
{
    $ch = curl_init($baseUrl . $path);
    if ($ch === false) {
        throw new RuntimeException('Gagal membuat cURL handle.');
    }

    $headers = ['Accept: application/json'];
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => $headers,
    ];

    if ($method === 'GET') {
        $options[CURLOPT_HTTPGET] = true;
    } else {
        $options[CURLOPT_CUSTOMREQUEST] = $method;
    }

    if ($payload !== null) {
        $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_THROW_ON_ERROR);
    }

    curl_setopt_array($ch, $options);

    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        throw new RuntimeException("cURL gagal untuk {$method} {$path}: {$error}");
    }

    /** @var array<string, mixed>|null $body */
    $body = $raw === '' ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

    return ['status' => $status, 'body' => $body];
}

/** Tampilkan ringkasan hasil request. */
function show(string $method, string $path, int $status, ?array $body): void
{
    $text = $body === null
        ? '(no content)'
        : (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

    $text = preg_replace('/"token":"[^"]*"/', '"token":"***"', $text) ?? $text;
    if (strlen($text) > 220) {
        $text = substr($text, 0, 217) . '...';
    }

    printf("%-6s %-32s -> %d  %s\n", $method, $path, $status, $text);
}

/** Pastikan status HTTP sesuai expectation. */
function expectStatus(int $actual, int $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException("{$label}: harapkan HTTP {$expected}, dapat {$actual}.");
    }
}

echo "Server : {$baseUrl}\n";
echo "Login  : {$email}\n\n";

$token = null;
$createdId = null;
$exitCode = 0;

try {
    // 1) GET publik: cek server hidup.
    $r = apiRequest($baseUrl, 'GET', '/health');
    show('GET', '/health', $r['status'], $r['body']);
    expectStatus($r['status'], 200, 'GET /health');

    // 2) POST login: dapatkan Bearer token.
    $r = apiRequest($baseUrl, 'POST', '/auth/login', ['email' => $email, 'password' => $password]);
    show('POST', '/auth/login', $r['status'], $r['body']);
    expectStatus($r['status'], 200, 'POST /auth/login');

    $token = $r['body']['token'] ?? null;
    if (!is_string($token) || $token === '') {
        throw new RuntimeException('Response login tidak mengandung token.');
    }

    // 3) POST: buat data pengumuman sebagai "task".
    $title = 'Tugas API ' . date('Y-m-d H:i:s');
    $r = apiRequest($baseUrl, 'POST', '/announcements', [
        'title' => $title,
        'body' => 'Dibuat oleh scripts/api-task.php untuk uji GET/POST/DELETE.',
        'author' => 'ApiTask',
        'pinned' => false,
    ], $token);
    show('POST', '/announcements', $r['status'], $r['body']);
    expectStatus($r['status'], 201, 'POST /announcements');

    $createdId = (string) ($r['body']['data']['id'] ?? '');
    if ($createdId === '') {
        throw new RuntimeException('Response POST tidak mengandung data.id.');
    }

    // 4) GET: ambil detail data yang baru dibuat.
    $path = '/announcements/' . $createdId;
    $r = apiRequest($baseUrl, 'GET', $path, null, $token);
    show('GET', $path, $r['status'], $r['body']);
    expectStatus($r['status'], 200, 'GET ' . $path);

    if ((string) ($r['body']['data']['id'] ?? '') !== $createdId) {
        throw new RuntimeException('GET mengembalikan id yang berbeda.');
    }

    // 5) DELETE: hapus data tersebut.
    $r = apiRequest($baseUrl, 'DELETE', $path, null, $token);
    show('DELETE', $path, $r['status'], $r['body']);
    expectStatus($r['status'], 204, 'DELETE ' . $path);
    $createdId = null;

    // 6) GET lagi: pastikan data sudah hilang.
    $r = apiRequest($baseUrl, 'GET', $path, null, $token);
    show('GET', $path, $r['status'], $r['body']);
    expectStatus($r['status'], 404, 'GET ' . $path . ' setelah delete');

    echo "\nSelesai: GET, POST, dan DELETE berhasil.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "\nGAGAL: " . $e->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    // Bersihkan data jika ada langkah yang gagal setelah POST.
    if ($createdId !== null && $token !== null) {
        try {
            apiRequest($baseUrl, 'DELETE', '/announcements/' . $createdId, null, $token);
            echo "Cleanup: data uji dihapus.\n";
        } catch (Throwable $e) {
            fwrite(STDERR, "Cleanup gagal: " . $e->getMessage() . PHP_EOL);
        }
    }
}

exit($exitCode);
