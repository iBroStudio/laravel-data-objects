<?php

declare(strict_types=1);

use IBroStudio\DataObjects\Dto\SshConfigDto;
use IBroStudio\DataObjects\ValueObjects\Authentication\SshAuthentication;
use IBroStudio\DataObjects\ValueObjects\Domain;
use IBroStudio\DataObjects\ValueObjects\IpAddress;
use IBroStudio\DataObjects\ValueObjects\SshConnection;
use IBroStudio\DataObjects\ValueObjects\SshKey;
use Spatie\Ssh\Ssh;

it('can instantiate SshConnection object value', function (IpAddress|Domain $host) {
    $connection = SshConnection::from(
        SshConfigDto::from([
            'host' => $host,
            'sshAuthentication' => SshAuthentication::from(
                username: fake()->userName,
                sshKey: SshKey::from(
                    reference: fake()->uuid,
                    privateKey: getFakeSshPrivateKey(),
                    passphrase: fake()->password,
                )
            ),
        ])
    );

    expect($connection)->toBeInstanceOf(SshConnection::class)
        ->and($connection->ssh)->toBeInstanceOf(Ssh::class);
})->with([
    'ip' => fn () => IpAddress::from(fake()->ipv4),
    'domain' => fn () => Domain::from('ibro.studio'),
]);

function makeSshConnection(): SshConnection
{
    return SshConnection::from(
        SshConfigDto::from([
            'host' => IpAddress::from(fake()->ipv4),
            'sshAuthentication' => SshAuthentication::from(
                username: fake()->userName,
                sshKey: SshKey::from(
                    reference: fake()->uuid,
                    privateKey: getFakeSshPrivateKey(),
                    passphrase: fake()->password,
                )
            ),
        ])
    );
}

it('returns a distinct ssh client with its own timeout', function () {
    $connection = makeSshConnection();

    $ssh = $connection->withTimeout(60);

    expect($ssh)->toBeInstanceOf(Ssh::class)
        ->not->toBe($connection->ssh)
        ->and(invade($ssh)->timeout)->toBe(60)
        ->and(invade($connection->ssh)->timeout)->toBe(0);

    $connection->cleanup();
});

it('keeps successive timeouts independent', function () {
    $connection = makeSshConnection();

    $long = $connection->withTimeout(60);
    $short = $connection->withTimeout(5);

    expect(invade($long)->timeout)->toBe(60)
        ->and(invade($short)->timeout)->toBe(5)
        ->and(invade($connection->ssh)->timeout)->toBe(0);

    $connection->cleanup();
});

function makeSshConnectionWithKnownHosts(?string $knownHostsFile, bool $acceptNewHostKey = false): SshConnection
{
    return SshConnection::from(
        SshConfigDto::from([
            'host' => IpAddress::from(fake()->ipv4),
            'sshAuthentication' => SshAuthentication::from(
                username: fake()->userName,
                sshKey: SshKey::from(
                    reference: fake()->uuid,
                    privateKey: getFakeSshPrivateKey(),
                    passphrase: fake()->password,
                )
            ),
            'knownHostsFile' => $knownHostsFile,
            'acceptNewHostKey' => $acceptNewHostKey,
        ])
    );
}

it('disables host key checking when no known hosts file is given', function () {
    $connection = makeSshConnectionWithKnownHosts(null);

    expect($connection->ssh->getExecuteCommand('ls'))
        ->toContain('-o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null');

    $connection->cleanup();
});

it('checks the host key against the given known hosts file', function () {
    $connection = makeSshConnectionWithKnownHosts('/tmp/known_hosts');

    $expected = '-o StrictHostKeyChecking=yes -o UserKnownHostsFile='.escapeshellarg('/tmp/known_hosts');

    expect($connection->ssh->getExecuteCommand('ls'))
        ->toContain($expected)
        ->not->toContain('StrictHostKeyChecking=no')
        ->and($connection->ssh->getUploadCommand('a', 'b'))
        ->toContain($expected)
        ->not->toContain('StrictHostKeyChecking=no');

    $connection->cleanup();
});

it('accepts a new host key when asked to', function () {
    $connection = makeSshConnectionWithKnownHosts('/tmp/known_hosts', acceptNewHostKey: true);

    expect($connection->ssh->getExecuteCommand('ls'))
        ->toContain('-o StrictHostKeyChecking=accept-new');

    $connection->cleanup();
});
