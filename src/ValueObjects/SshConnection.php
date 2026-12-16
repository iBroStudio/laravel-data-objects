<?php

declare(strict_types=1);

namespace IBroStudio\DataObjects\ValueObjects;

use IBroStudio\DataObjects\Dto\SshConfigDto;
use IBroStudio\DataObjects\Facades\SshCommand;
use IBroStudio\DataObjects\Testing\FakeSsh;
use Illuminate\Support\Facades\File;
use Spatie\Ssh\Ssh;

final class SshConnection extends ValueObject
{
    public readonly Ssh|FakeSsh $ssh;

    private TempFolder $tempFolder;

    public function __construct(public SshConfigDto $config)
    {
        $this->tempFolder = TempFolder::from(deleteWhenDestroyed: false);

        $ssh = SshCommand::create(
            $this->config->sshAuthentication->username,
            $this->config->host->value,
            $this->config->port
        );

        if (is_null($this->config->knownHostsFile)) {
            $ssh->disableStrictHostKeyChecking();
        } else {
            $strictHostKeyChecking = $this->config->acceptNewHostKey ? 'accept-new' : 'yes';

            $ssh->addExtraOption(
                '-o StrictHostKeyChecking='.$strictHostKeyChecking
                .' -o UserKnownHostsFile='.escapeshellarg($this->config->knownHostsFile)
            );
        }

        $this->ssh = $ssh;

        if (! is_null($this->config->sshAuthentication->sshKey->privateKey)) {
            $this->addPrivateKey();
        }

        if (! is_null($this->config->sshAuthentication->sshKey->passphrase)) {
            $this->addPassphrase();
        }

        parent::__construct($this->config->host);
    }

    /**
     * Returns a copy of the SSH client with its own timeout (0 = no limit).
     *
     * $ssh is shared by the whole model instance: a timeout set on it
     * spills over onto every later command. Each gesture gets its own copy,
     * so the cached client is never modified.
     */
    public function withTimeout(int $seconds): Ssh|FakeSsh
    {
        return (clone $this->ssh)->setTimeout($seconds);
    }

    public function cleanup(): void
    {
        $this->tempFolder->delete();
    }

    private function addPrivateKey(): void
    {
        $privateKeyPath = $this->tempFolder->path(uniqid().'.private');

        File::put($privateKeyPath, $this->config->sshAuthentication->sshKey->privateKey->decrypt());

        File::chmod($privateKeyPath, 0600);

        $this->ssh->usePrivateKey($privateKeyPath);
    }

    private function addPassphrase(): void
    {
        $this->ssh->usePassword($this->config->sshAuthentication->sshKey->passphrase->decrypt());
    }
}
