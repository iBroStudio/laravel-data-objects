<?php

declare(strict_types=1);

namespace IBroStudio\DataObjects\Dto\Disks;

use IBroStudio\DataObjects\Concerns\DiskDtoWithAuth;
use IBroStudio\DataObjects\Contracts\DiskDtoContract;
use IBroStudio\DataObjects\Enums\DiskDriverEnum;
use IBroStudio\DataObjects\ValueObjects\Authentication\AuthenticationAbstract;
use Spatie\LaravelData\Data;

class SftpDiskDto extends Data implements DiskDtoContract
{
    use DiskDtoWithAuth;

    public function __construct(
        public DiskDriverEnum $driver,
        public string $host,
        public AuthenticationAbstract $auth,
        public int $port = 22,
        public string $root = '/',
        public bool $useAgent = true,
        public ?string $knownHostsFile = null,
        public bool $acceptNewHostKey = false,
    ) {}

    public function toDiskConfig(): array
    {
        return [
            ...$this->hostKeyConfig(),
            'driver' => 'sftp',
            'host' => $this->host,
            'root' => $this->root,
            'username' => $this->auth->username,
            'privateKey' => $this->auth->sshKey->privateKey->decrypt(),
            'port' => $this->port,
            'useAgent' => $this->useAgent,
        ];
    }

    /**
     * Strict host key check: fingerprints and host key algorithms read from
     * the caller's known_hosts file. Empty when there is nothing to enforce.
     *
     * @return array{hostFingerprint?: list<string>, preferredAlgorithms?: array{hostkey: list<string>}}
     */
    private function hostKeyConfig(): array
    {
        if ($this->acceptNewHostKey || $this->knownHostsFile === null) {
            return [];
        }

        $keys = $this->knownHostKeys();

        if ($keys === []) {
            return [];
        }

        $fingerprints = [];
        $algorithms = [];

        foreach ($keys as [$type, $key]) {
            $fingerprints[] = $this->fingerprint($type, $key);

            $typeAlgorithms = $type === 'ssh-rsa'
                ? ['rsa-sha2-512', 'rsa-sha2-256', 'ssh-rsa']
                : [$type];

            foreach ($typeAlgorithms as $algorithm) {
                if (! in_array($algorithm, $algorithms, true)) {
                    $algorithms[] = $algorithm;
                }
            }
        }

        return [
            'hostFingerprint' => $fingerprints,
            'preferredAlgorithms' => ['hostkey' => $algorithms],
        ];
    }

    /**
     * Keys of the known_hosts lines that name this host and port.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function knownHostKeys(): array
    {
        if ($this->knownHostsFile === null || ! is_file($this->knownHostsFile)) {
            return [];
        }

        $lines = file($this->knownHostsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            return [];
        }

        $expectedHost = $this->port === 22 ? $this->host : '['.$this->host.']:'.$this->port;
        $keys = [];

        foreach ($lines as $line) {
            $line = mb_trim($line);

            if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '|1|')) {
                continue;
            }

            $fields = preg_split('/\s+/', $line);

            if ($fields === false || count($fields) < 3) {
                continue;
            }

            if (! in_array($expectedHost, explode(',', $fields[0]), true)) {
                continue;
            }

            $keys[] = [$fields[1], $fields[2]];
        }

        return $keys;
    }

    /**
     * Same algorithm and format as Flysystem's SftpConnectionProvider.
     */
    private function fingerprint(string $type, string $key): string
    {
        $algorithm = $type === 'ssh-rsa' ? 'md5' : 'sha512';

        return implode(':', mb_str_split(hash($algorithm, (string) base64_decode($key)), 2));
    }
}
