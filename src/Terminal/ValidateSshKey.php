<?php

declare(strict_types=1);

namespace IBroStudio\DataObjects\Terminal;

use Closure;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

abstract class ValidateSshKey
{
    public function __construct(
        private readonly string $content
    ) {}

    protected function isPrivateKey(): bool
    {
        return $this->withKeyFile(
            fn (string $path): bool => $this->hasFingerprint($path)
                && $this->hasOutput($this->derivePublicKey($path))
        );
    }

    protected function isPublicKey(): bool
    {
        if ($this->hasPrivateKeyHeader()) {
            return false;
        }

        return $this->withKeyFile(
            fn (string $path): bool => $this->hasFingerprint($path)
                && ! $this->derivePublicKey($path)->successful()
        );
    }

    private function hasPrivateKeyHeader(): bool
    {
        return preg_match('/-----BEGIN (?:[A-Z0-9]+ )*PRIVATE KEY-----/', $this->content) === 1;
    }

    /**
     * @param  Closure(string): bool  $callback
     */
    private function withKeyFile(Closure $callback): bool
    {
        $path = tempnam(sys_get_temp_dir(), 'ssh-key-');

        if ($path === false) {
            throw new RuntimeException('Unable to create a temporary file to validate the SSH key.');
        }

        try {
            File::chmod($path, 0600);
            File::put($path, $this->content);

            return $callback($path);
        } finally {
            File::delete($path);
        }
    }

    private function hasFingerprint(string $path): bool
    {
        return $this->hasOutput(Process::run('ssh-keygen -lf '.$path));
    }

    private function derivePublicKey(string $path): ProcessResult
    {
        return Process::run('ssh-keygen -yf '.$path);
    }

    private function hasOutput(ProcessResult $result): bool
    {
        return $result->successful() && ! empty($result->output());
    }
}
