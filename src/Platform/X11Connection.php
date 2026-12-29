<?php

declare(strict_types=1);

namespace Phpromium\Platform;

use RuntimeException;

final class X11Connection
{
    private const TCP_BASE_PORT = 6000;
    private const CONNECT_TIMEOUT = 5;
    private const LITTLE_ENDIAN = 'l';
    private const PROTOCOL_VERSION = 11;
    private const SETUP_ACCEPTED = 1;
    private const PACKET_SIZE = 32;
    private const READ_SIZE = 65536;
    private const MAX_NUMBERS = 1024;
    private const BITS_PER_NUMBER = 32;

    public readonly X11Setup $setup;
    /** @var resource */
    private $socket;
    private string $buffer = '';
    /** @var list<string> */
    private array $pendingEvents = [];
    private int $resourceCount = 0;
    /** @var array<string,int> */
    private array $atoms = [];

    public function __construct()
    {
        if (!preg_match('/^(.*):(\d+)/', (string) getenv('DISPLAY'), $match)) {
            throw new RuntimeException('DISPLAY is not set. Run under X11/XWayland or use --screenshot.');
        }
        [, $host, $display] = $match;
        $this->socket = self::connect($host, $display);
        $this->setup = $this->handshake($display);
    }

    /** @return resource */
    private static function connect(string $host, string $display)
    {
        $address = $host === '' || $host === 'unix'
            ? "unix:///tmp/.X11-unix/X$display"
            : "tcp://$host:" . (self::TCP_BASE_PORT + (int) $display);
        $socket = @stream_socket_client($address, $code, $error, self::CONNECT_TIMEOUT);

        return $socket ?: throw new RuntimeException("Could not connect to the X server: $error");
    }

    private function handshake(string $display): X11Setup
    {
        [$protocol, $cookie] = Xauthority::credentials($display);
        $this->send(
            pack('a1xvvvvx2', self::LITTLE_ENDIAN, self::PROTOCOL_VERSION, 0, strlen($protocol), strlen($cookie))
            . self::pad($protocol)
            . self::pad($cookie),
        );
        $header = $this->read(8);
        $data = $this->read(4 * unpack('v', $header, 6)[1]);
        if (ord($header[0]) !== self::SETUP_ACCEPTED) {
            throw new RuntimeException('X server refused the connection: ' . trim(substr($data, 0, ord($header[1]))));
        }

        return new X11Setup($data);
    }

    public function request(X11Request $request, int $detail, string $payload): void
    {
        $this->requestExtension($request->value, $detail, $payload);
    }

    public function requestExtension(int $opcode, int $detail, string $payload): void
    {
        $payload = self::pad($payload);
        $this->send(pack('CCv', $opcode, $detail, 1 + (strlen($payload) >> 2)) . $payload);
    }

    public function newId(): int
    {
        return $this->setup->resourceBase + $this->resourceCount++;
    }

    public function awaitReply(): string
    {
        while (true) {
            $packet = $this->readPacket();
            $event = X11Event::tryFrom(ord($packet[0]));
            if ($event === X11Event::Reply) {
                return $packet;
            }
            if ($event === X11Event::Error) {
                throw new RuntimeException('X11 error ' . ord($packet[1]) . ' no opcode ' . ord($packet[10]));
            }
            $this->pendingEvents[] = $packet;
        }
    }

    public function internAtom(string $name): int
    {
        $this->requestAtom($name);

        return $this->receiveAtom();
    }

    private function requestAtom(string $name): void
    {
        $this->request(X11Request::InternAtom, 0, pack('vx2', strlen($name)) . $name);
    }

    private function receiveAtom(): int
    {
        return unpack('V', $this->awaitReply(), 8)[1];
    }

    public function atom(X11Atom $atom): int
    {
        if ($this->atoms === []) {
            array_map(fn(X11Atom $atom) => $this->requestAtom($atom->value), X11Atom::cases());
            foreach (X11Atom::cases() as $case) {
                $this->atoms[$case->value] = $this->receiveAtom();
            }
        }

        return $this->atoms[$atom->value];
    }

    /** @return list<int> */
    public function readNumbers(int $window, int $property, int $type): array
    {
        $this->request(X11Request::GetProperty, 0, pack('V5', $window, $property, $type, 0, self::MAX_NUMBERS));
        $reply = $this->awaitReply();
        $count = ord($reply[1]) === self::BITS_PER_NUMBER ? unpack('V', $reply, 16)[1] : 0;

        return $count === 0 ? [] : array_values(unpack("V$count", $reply, self::PACKET_SIZE));
    }

    public function changeProperty(int $window, int $property, int $type, int $bitsPerItem, string $data): void
    {
        $itemCount = intdiv(strlen($data) * 8, $bitsPerItem);
        $this->request(X11Request::ChangeProperty, 0, pack('VVVCx3V', $window, $property, $type, $bitsPerItem, $itemCount) . $data);
    }

    public function close(): void
    {
        fclose($this->socket);
    }

    public function nextPacket(float $wait): ?string
    {
        if ($this->pendingEvents !== []) {
            return array_shift($this->pendingEvents);
        }

        return strlen($this->buffer) >= self::PACKET_SIZE || $this->hasIncomingData($wait) ? $this->readPacket() : null;
    }

    private function hasIncomingData(float $wait): bool
    {
        $readable = [$this->socket];
        $writable = $exceptional = null;

        return (bool) @stream_select($readable, $writable, $exceptional, (int) $wait, (int) (fmod($wait, 1) * 1e6));
    }

    private function readPacket(): string
    {
        $packet = $this->read(self::PACKET_SIZE);
        if (ord($packet[0]) !== X11Event::Reply->value) {
            return $packet;
        }

        return $packet . $this->read(4 * unpack('V', $packet, 4)[1]);
    }

    private function read(int $length): string
    {
        while (strlen($this->buffer) < $length) {
            $chunk = fread($this->socket, self::READ_SIZE);
            if ($chunk === false || ($chunk === '' && feof($this->socket))) {
                throw new RuntimeException('Connection to the X server lost');
            }
            $this->buffer .= $chunk;
        }
        $data = substr($this->buffer, 0, $length);
        $this->buffer = substr($this->buffer, $length);

        return $data;
    }

    private function send(string $data): void
    {
        for ($sent = 0; $sent < strlen($data); $sent += $written) {
            $written = @fwrite($this->socket, substr($data, $sent));
            if (!$written) {
                throw new RuntimeException('Connection to the X server lost');
            }
        }
    }

    private static function pad(string $data): string
    {
        return $data . str_repeat("\0", -strlen($data) & 3);
    }
}
