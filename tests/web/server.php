<?php

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = file_get_contents('php://input');
$send = static function (string $type, string $content): void {
    header("Content-Type: $type");
    echo $content;
};

match ($path) {
    '/', '/route' => $send('text/html', file_get_contents(__DIR__ . '/network.html')),
    '/slow.js' => usleep(250000) ?? $send('text/javascript', 'order.push("slow");'),
    '/head.js' => $send('text/javascript', 'window.order = ["head"];'),
    '/sheet.css' => $send('text/css', 'body{margin:0}'),
    '/deferred.js' => $send('text/javascript', 'order.push("deferred");'),
    '/delay' => usleep(200000) ?? $send('text/plain', 'delayed'),
    '/echo' => $send('application/json', json_encode(['method' => $_SERVER['REQUEST_METHOD'], 'body' => $body, 'type' => $_SERVER['CONTENT_TYPE'] ?? '', 'header' => $_SERVER['HTTP_X_TEST'] ?? '', 'cookie' => $_SERVER['HTTP_COOKIE'] ?? '', 'fields' => $_POST])),
    '/cookie' => header('Set-Cookie: session=1; HttpOnly; Path=/') ?? $send('text/plain', 'set'),
    '/redirect' => header('Location: /echo', true, 302),
    '/gzip' => header('Content-Encoding: gzip') ?? $send('text/plain', gzencode(str_repeat('compressed ', 1000))),
    '/chunked' => (static function (): void {
        header('Content-Type: text/plain');
        foreach (['one ', 'two ', 'three'] as $part) {
            echo $part;
            flush();
            usleep(20000);
        }
    })(),
    '/form' => $send('text/html', '<p id="request">' . $_SERVER['REQUEST_METHOD'] . ' ' . htmlspecialchars($body) . '</p><p id="referrer">' . htmlspecialchars($_SERVER['HTTP_REFERER'] ?? '') . '</p>'),
    '/busy' => $send('text/html', '<body style="margin:0"><div id="box" style="height:300px;background:#00f"></div><script>const box = document.getElementById("box"), wait = time => { const end = Date.now() + time; while (Date.now() < end); }; wait(900); box.style.height = "500px"; wait(2500); box.style.height = "100px";</script>'),
    '/late' => $send('text/html', '<title>early</title><script>setTimeout(() => { const end = Date.now() + 600; while (Date.now() < end); setTimeout(() => { document.title = "late"; }, 20); }, 20);</script>'),
    '/redirecting' => $send('text/html', '<script>location.replace("/form")</script>'),
    default => http_response_code(404) ?: $send('text/plain', 'missing'),
};
