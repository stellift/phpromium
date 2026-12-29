<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class Clipboard
{
    private const ATOM_TYPE = 4;
    private const MAX_LENGTH = 65536;
    private const EVENT_SIZE = 32;

    private readonly int $clipboard;
    private readonly int $targets;
    private readonly int $property;
    private string $offered = '';

    public function __construct(private readonly X11Connection $connection, private readonly int $window, private readonly int $utf8String)
    {
        $this->clipboard = $connection->internAtom('CLIPBOARD');
        $this->targets = $connection->internAtom('TARGETS');
        $this->property = $connection->internAtom('PHPROMIUM_CLIPBOARD');
    }

    public function request(): void
    {
        $this->connection->request(X11Request::ConvertSelection, 0, pack('V5', $this->window, $this->clipboard, $this->utf8String, $this->property, 0));
    }

    public function offer(string $text): void
    {
        $this->offered = substr($text, 0, self::MAX_LENGTH);
        $this->connection->request(X11Request::SetSelectionOwner, 0, pack('V3', $this->window, $this->clipboard, 0));
    }

    public function receive(string $packet): string
    {
        if (unpack('V', $packet, 20)[1] === 0) {
            return '';
        }
        $this->connection->request(X11Request::GetProperty, 1, pack('V5', $this->window, $this->property, 0, 0, self::MAX_LENGTH >> 2));
        $reply = $this->connection->awaitReply();
        $isText = unpack('V', $reply, 8)[1] === $this->utf8String;

        return $isText ? substr($reply, self::EVENT_SIZE, unpack('V', $reply, 16)[1]) : '';
    }

    public function answer(string $packet): void
    {
        ['time' => $time, 'requestor' => $requestor, 'selection' => $selection, 'target' => $target, 'property' => $property] = unpack('Vtime/Vowner/Vrequestor/Vselection/Vtarget/Vproperty', $packet, 4);
        $property = $property === 0 ? $target : $property;
        if ($target === $this->targets) {
            $this->connection->changeProperty($requestor, $property, self::ATOM_TYPE, 32, pack('V2', $this->targets, $this->utf8String));
        } elseif ($target === $this->utf8String) {
            $this->connection->changeProperty($requestor, $property, $this->utf8String, 8, $this->offered);
        } else {
            $property = 0;
        }
        $event = pack('CxvV5', X11Event::SelectionNotify->value, 0, $time, $requestor, $selection, $target, $property);
        $this->connection->request(X11Request::SendEvent, 0, pack('VV', $requestor, 0) . str_pad($event, self::EVENT_SIZE, "\0"));
    }
}
