<?php
/**
 * Small ZIP writer and reader for Excel files and backups. It works without the
 * PHP zip extension, and streams, so large backups do not fill the memory.
 */
final class ZipWriter
{
    /** @var resource */
    private $out;
    private array $entries = [];

    public function __construct(private string $path)
    {
        $out = fopen($path, 'w+b');
        if ($out === false) {
            throw new RuntimeException('Could not create the file.');
        }
        $this->out = $out;
    }

    public function addString(string $name, string $data): void
    {
        $this->add($name, [$data]);
    }

    public function addFile(string $name, string $path): void
    {
        $this->add($name, (function () use ($path) {
            $in = fopen($path, 'rb');
            while (!feof($in)) {
                yield (string) fread($in, 262144);
            }
            fclose($in);
        })());
    }

    /** @param iterable<string> $chunks */
    public function add(string $name, iterable $chunks): void
    {
        $offset = ftell($this->out);
        fwrite($this->out, str_repeat("\0", 30) . $name); // the header is written when the sizes are known
        $crc = hash_init('crc32b');
        $deflate = deflate_init(ZLIB_ENCODING_RAW, ['level' => 6]);
        $size = $packed = 0;
        foreach ($chunks as $chunk) {
            if ($chunk === '') {
                continue;
            }
            hash_update($crc, $chunk);
            $size += strlen($chunk);
            $packed += $this->write(deflate_add($deflate, $chunk, ZLIB_NO_FLUSH));
        }
        $packed += $this->write(deflate_add($deflate, '', ZLIB_FINISH));
        $common = pack('vvvvvVVVvv', 20, 0x0800, 8, 0, 0x5A21, hexdec(hash_final($crc)), $packed, $size, strlen($name), 0);
        $end = ftell($this->out);
        fseek($this->out, $offset);
        fwrite($this->out, "PK\x03\x04" . $common);
        fseek($this->out, $end);
        $this->entries[] = "PK\x01\x02" . pack('v', 20) . $common . pack('vvvVV', 0, 0, 0, 0, $offset) . $name;
    }

    public function close(): void
    {
        $start = ftell($this->out);
        $size = $this->write(implode('', $this->entries));
        $n = count($this->entries);
        $this->write("PK\x05\x06" . pack('vvvvVVv', 0, 0, $n, $n, $size, $start, 0));
        fclose($this->out);
    }

    private function write(string $data): int
    {
        if ($data !== '' && fwrite($this->out, $data) !== strlen($data)) {
            throw new RuntimeException('Could not create the file.');
        }
        return strlen($data);
    }
}

final class ZipReader
{
    /** @var resource */
    private $in;
    /** @var array<string, array{offset: int, packed: int, size: int, method: int, crc: int}> */
    private array $entries = [];

    public function __construct(string $path)
    {
        $in = @fopen($path, 'rb');
        $length = $in ? (int) filesize($path) : 0;
        if (!$in || $length < 22) {
            throw new RuntimeException('This file could not be read.');
        }
        $this->in = $in;
        $tail = min($length, 65557);
        fseek($in, $length - $tail);
        $data = $this->bytes($tail);
        $at = strrpos($data, "PK\x05\x06");
        if ($at === false || strlen($data) < $at + 22) {
            throw new RuntimeException('This file could not be read.');
        }
        $end = unpack('vdisk/vstart/vhere/vtotal/Vsize/Voffset', substr($data, $at + 4, 16));
        fseek($in, $end['offset']);
        $list = $this->bytes($end['size']);
        for ($i = 0, $p = 0; $i < $end['total']; $i++) {
            if (substr($list, $p, 4) !== "PK\x01\x02" || strlen($list) < $p + 46) {
                throw new RuntimeException('This file could not be read.');
            }
            $h = unpack('vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vpacked/Vsize/vname/vextra/vcomment/vdisk/vin/Vout/Voffset', substr($list, $p + 4, 42));
            $this->entries[substr($list, $p + 46, $h['name'])] = ['offset' => $h['offset'], 'packed' => $h['packed'], 'size' => $h['size'], 'method' => $h['method'], 'crc' => $h['crc']];
            $p += 46 + $h['name'] + $h['extra'] + $h['comment'];
        }
    }

    /** @return string[] */
    public function names(): array
    {
        return array_map('strval', array_keys($this->entries));
    }

    public function has(string $name): bool
    {
        return isset($this->entries[$name]);
    }

    public function size(string $name): int
    {
        return $this->entries[$name]['size'] ?? 0;
    }

    /** Whole content of a small entry. */
    public function read(string $name, int $max = 67108864): string
    {
        if ($this->size($name) > $max) {
            throw new RuntimeException('This file is too large.');
        }
        return implode('', iterator_to_array($this->chunks($name), false));
    }

    /** @return Generator<string> the unpacked content in pieces; damaged data stops with an error */
    public function chunks(string $name): Generator
    {
        $entry = $this->entries[$name] ?? throw new RuntimeException('This file could not be read.');
        fseek($this->in, $entry['offset']);
        $head = $this->bytes(30);
        if (!str_starts_with($head, "PK\x03\x04") || !in_array($entry['method'], [0, 8], true)) {
            throw new RuntimeException('This file could not be read.');
        }
        $lengths = unpack('vname/vextra', substr($head, 26, 4));
        $at = $entry['offset'] + 30 + $lengths['name'] + $lengths['extra'];
        $inflate = $entry['method'] === 8 ? inflate_init(ZLIB_ENCODING_RAW) : null;
        $crc = hash_init('crc32b');
        $size = 0;
        for ($left = $entry['packed']; $left > 0;) {
            fseek($this->in, $at); // another entry may have been read in between
            $piece = $this->bytes(min($left, 65536));
            $at += strlen($piece);
            $left -= strlen($piece);
            $data = $inflate ? @inflate_add($inflate, $piece) : $piece;
            if ($data === false || ($size += strlen($data)) > $entry['size']) {
                throw new RuntimeException('This file is damaged.');
            }
            hash_update($crc, $data);
            yield $data;
        }
        if ($size !== $entry['size'] || hexdec(hash_final($crc)) !== $entry['crc']) {
            throw new RuntimeException('This file is damaged.');
        }
    }

    private function bytes(int $length): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $piece = fread($this->in, $length - strlen($data));
            if ($piece === false || $piece === '') {
                throw new RuntimeException('This file is damaged.');
            }
            $data .= $piece;
        }
        return $data;
    }
}
