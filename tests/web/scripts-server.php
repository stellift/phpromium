<?php

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: text/javascript');
match ($path) {
    '/cookies' => (static function (): void {
        header('Set-Cookie: added=1; Path=/');
        header('Set-Cookie: gone=; Path=/; Max-Age=0', false);
        echo $_SERVER['HTTP_COOKIE'] ?? '';
    })(),
    '/redirect' => header('Location: /moved?x=1', true, 302),
    '/moved' => print('moved'),
    '/large', '/late-large' => (static function () use ($path): void {
        $path === '/late-large' && usleep(400000);
        echo str_repeat("/* filler */\n", 20000), "function large() { return 'é'; }\nconsole.log(large());\n";
    })(),
    '/half' => print(str_repeat('x', 60000)),
    '/slow.css' => (static function (): void {
        header('Content-Type: text/css');
        usleep(500000);
        echo '#box { width: 50px }';
    })(),
    '/page' => (static function (): void {
        header('Content-Type: text/html');
        echo '<!DOCTYPE html><link rel=preload as=script href=/large><style>#box { width: 200px }</style><div id=box>x</div><p id=out></p><script src=/large></script><script>',
            'addEventListener("load", () => setTimeout(() => { const link = document.createElement("link"); link.rel = "stylesheet"; link.href = "/slow.css"; document.head.append(link);',
            'const start = performance.now(); const width = box.offsetWidth; out.textContent = [typeof large, width, performance.now() - start < 300].join();',
            'link.onload = () => { out.textContent += "," + box.offsetWidth } }))</script>';
    })(),
    default => http_response_code(404),
};
