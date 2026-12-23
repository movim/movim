<?php

namespace Movim\Librairies;

use Psr\Http\Message\ResponseInterface;
use React\Http\Browser;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;
use React\Stream\WritableResourceStream;
use RuntimeException;
use Throwable;

class VRMHandler
{
    private const MAX_FILE_SIZE = 20000000;
    private const FILE_TYPE = 'model/vrml';
    private const HASH_ALGO = 'sha256';

    public string $filename;

    public function fromUpload(string $id): ?string
    {
        if (
            $_FILES[$id]['size'] >= self::MAX_FILE_SIZE
            || $_FILES[$id]['type'] != self::FILE_TYPE
        ) {
            return null;
        }

        $tempFile = $_FILES[$id]['tmp_name'];

        $this->filename = hash_file(self::HASH_ALGO, $tempFile) . '.vrm';

        move_uploaded_file($tempFile, PUBLIC_VRMS_PATH . $this->filename);

        return $this->filename;
    }

    public function fromUrl(string $url, string $hash): PromiseInterface
    {
        $browser = (new Browser)->withTimeout(30);

        return $browser->requestStreaming('GET', $url)->then(function (ResponseInterface $response) use ($url, $hash) {
            $tmp    = PUBLIC_VRMS_PATH . hash(self::HASH_ALGO, $url) . '.part';
            $out    = new WritableResourceStream(fopen($tmp, 'wb'));
            $body   = $response->getBody();
            $done   = new Deferred;
            $failed = false;
            $bytes  = 0;

            $fail = function (Throwable $e) use (&$failed, $body, $out, $tmp, $done) {
                if ($failed) {
                    return;
                }
                $failed = true;
                $body->close();
                $out->close();
                @unlink($tmp);
                $done->reject($e);
            };

            $body->on('data', function (string $chunk) use (&$bytes, $fail) {
                if (($bytes += strlen($chunk)) > self::MAX_FILE_SIZE) {
                    $fail(new RuntimeException('The VRM file is too large'));
                }
            });
            $body->on('error', $fail);
            $out->on('error', $fail);

            // The body ending closes $out once everything is written
            $out->on('close', function () use (&$failed, $tmp, $hash, $done) {
                if ($failed) {
                    return;
                }
                // A .vrm is a binary glTF file: it starts with "glTF"

                if (file_get_contents($tmp, false, null, 0, 4) !== 'glTF') {
                    @unlink($tmp);
                    $done->reject(new RuntimeException('This is not a VRM file'));
                    return;
                }

                $hashFile = hash_file(self::HASH_ALGO, $tmp);

                if ($hashFile == $hash) {
                    $this->filename = $hashFile . '.vrm';
                    $path = PUBLIC_VRMS_PATH . $this->filename;
                    rename($tmp, $path);

                    $done->resolve($path);
                }
            });

            $body->pipe($out);

            return $done->promise();
        });
    }

    public function fromfilename(string $filename): bool
    {
        if (file_exists(PUBLIC_VRMS_PATH . $filename)) {
            $this->filename = $filename;
            return true;
        }

        return false;
    }

    public function fromHash(string $hash): bool
    {
        if (file_exists(PUBLIC_VRMS_PATH . $hash . '.vrm')) {
            $this->filename = $hash . '.vrm';
            return true;
        }

        return false;
    }

    public function getHash(): string
    {
        return hash_file(self::HASH_ALGO, PUBLIC_VRMS_PATH . $this->filename);
    }

    public function getUrl(): string
    {
        return BASE_URI . VRM_DIR . $this->filename;
    }
}
