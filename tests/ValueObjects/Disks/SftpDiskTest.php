<?php

declare(strict_types=1);

use IBroStudio\DataObjects\Dto\Disks\SftpDiskDto;
use IBroStudio\DataObjects\Dto\SshConfigDto;
use IBroStudio\DataObjects\Enums\DiskDriverEnum;
use IBroStudio\DataObjects\ValueObjects\Authentication\SshAuthentication;
use IBroStudio\DataObjects\ValueObjects\Disk;
use IBroStudio\DataObjects\ValueObjects\IpAddress;
use IBroStudio\DataObjects\ValueObjects\SshKey;
use Illuminate\Contracts\Filesystem\Filesystem;

/*
it('can instantiate Ftp Disk object value with basic auth', function () {
    $disk = Disk::from(...sftp_basic_properties());

    expect($disk)->toBeInstanceOf(Disk::class)
        ->and($disk->filesystem)
        ->toBeInstanceOf(Filesystem::class);
});
*/

it('can instantiate Ftp Disk object value with ssh auth', function () {
    $disk = Disk::from(...sftp_ssh_properties());

    expect($disk)->toBeInstanceOf(Disk::class)
        ->and($disk->filesystem)
        ->toBeInstanceOf(Filesystem::class);
});

const SFTP_TEST_ED25519_KEY = 'AAAAC3NzaC1lZDI1NTE5AAAAICNTXzVOHO0mFlC7W946bSBNl/3K2ilnbcqIR6fLiR4F';

const SFTP_TEST_ED25519_FINGERPRINT = '00:d8:d1:33:74:e4:fe:e6:e4:aa:e7:f8:9b:8a:a6:61:5f:d6:72:bd:a7:f8:73:00:84:29:c2:59:ea:73:62:24:83:67:11:58:01:3b:1f:88:32:18:f0:95:73:75:10:ce:ce:15:e2:c1:61:c2:4f:49:17:72:9a:dd:2e:65:0c:7b';

const SFTP_TEST_RSA_FINGERPRINT = 'c4:44:c4:c7:1a:fd:fe:4d:2f:1a:85:79:e3:17:30:bc';

it('pins the ed25519 host key from known_hosts on port 22', function () {
    $config = SftpDiskDto::from([
        ...sftp_ssh_properties(),
        'host' => '203.0.113.10',
        'knownHostsFile' => sftp_known_hosts_file(implode(PHP_EOL, [
            '# managed by the caller',
            '',
            '|1|c29tZXNhbHQ=|c29tZWhhc2g= ssh-ed25519 '.SFTP_TEST_ED25519_KEY,
            '198.51.100.7 ssh-ed25519 '.SFTP_TEST_ED25519_KEY,
            'example.test,203.0.113.10 ssh-ed25519 '.SFTP_TEST_ED25519_KEY,
        ])),
    ])->toDiskConfig();

    expect($config['hostFingerprint'])->toBe([SFTP_TEST_ED25519_FINGERPRINT])
        ->and($config['preferredAlgorithms'])->toBe(['hostkey' => ['ssh-ed25519']]);
});

it('pins the rsa host key from known_hosts on a custom port', function () {
    $publicKey = explode(' ', mb_trim(File::get(__DIR__.'/../../Support/Ssh/test.pub')));

    $config = SftpDiskDto::from([
        ...sftp_ssh_properties(),
        'host' => '203.0.113.10',
        'port' => 2222,
        'knownHostsFile' => sftp_known_hosts_file(implode(PHP_EOL, [
            '203.0.113.10 ssh-ed25519 '.SFTP_TEST_ED25519_KEY,
            '[203.0.113.10]:2222 ssh-rsa '.$publicKey[1],
        ])),
    ])->toDiskConfig();

    expect($config['hostFingerprint'])->toBe([SFTP_TEST_RSA_FINGERPRINT])
        ->and($config['preferredAlgorithms'])->toBe(['hostkey' => ['rsa-sha2-512', 'rsa-sha2-256', 'ssh-rsa']]);
});

it('does not pin the host key', function (array $overrides) {
    $config = SftpDiskDto::from([
        ...sftp_ssh_properties(),
        'host' => '203.0.113.10',
        ...$overrides,
    ])->toDiskConfig();

    expect($config)->not->toHaveKey('hostFingerprint')
        ->and($config)->not->toHaveKey('preferredAlgorithms');
})->with([
    'accept-new mode' => fn () => [
        'knownHostsFile' => sftp_known_hosts_file('203.0.113.10 ssh-ed25519 '.SFTP_TEST_ED25519_KEY),
        'acceptNewHostKey' => true,
    ],
    'no known_hosts file' => fn () => [],
    'only another host' => fn () => [
        'knownHostsFile' => sftp_known_hosts_file('198.51.100.7 ssh-ed25519 '.SFTP_TEST_ED25519_KEY),
    ],
]);

it('passes the known_hosts settings from SshConfigDto to the disk', function () {
    $knownHostsFile = sftp_known_hosts_file('203.0.113.10 ssh-ed25519 '.SFTP_TEST_ED25519_KEY);

    $sshConfig = SshConfigDto::from([
        'host' => IpAddress::from('203.0.113.10'),
        'sshAuthentication' => SshAuthentication::from(
            username: fake()->userName,
            sshKey: SshKey::from(
                reference: fake()->uuid,
                privateKey: getFakeSshPrivateKey(),
            )
        ),
        'knownHostsFile' => $knownHostsFile,
    ]);

    $sftp = $sshConfig->toSftp();

    expect($sftp['knownHostsFile'])->toBe($knownHostsFile)
        ->and($sftp['acceptNewHostKey'])->toBeFalse();

    $disk = Disk::from(...$sftp);

    expect($disk)->toBeInstanceOf(Disk::class)
        ->and($disk->filesystem)->toBeInstanceOf(Filesystem::class)
        ->and($disk->value->toDiskConfig()['hostFingerprint'])->toBe([SFTP_TEST_ED25519_FINGERPRINT]);
});

function sftp_known_hosts_file(string $content): string
{
    $file = tempnam(sys_get_temp_dir(), 'known_hosts_');
    file_put_contents($file, $content.PHP_EOL);

    return $file;
}

function sftp_basic_properties(): array
{
    return [
        'driver' => DiskDriverEnum::Sftp,
        'host' => fake()->ipv4(),
        'auth' => [
            'username' => fake()->username(),
            'password' => fake()->password(),
        ],
    ];
}

function sftp_ssh_properties(): array
{
    return [
        'driver' => DiskDriverEnum::Sftp,
        'host' => fake()->ipv4(),
        'auth' => [
            'username' => fake()->username,
            'sshKey' => [
                'reference' => fake()->uuid,
                'privateKey' => getFakeSshPrivateKey(),
            ],
        ],
    ];
}
