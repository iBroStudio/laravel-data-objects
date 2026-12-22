<?php

declare(strict_types=1);

use IBroStudio\DataObjects\Terminal\ValidateSshPrivateKey;
use IBroStudio\DataObjects\Terminal\ValidateSshPublicKey;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    File::deleteDirectory(storage_path('ssh'));

    $this->temporaryFiles = glob(sys_get_temp_dir().'/ssh-key-*');
});

afterEach(function () {
    expect(glob(sys_get_temp_dir().'/ssh-key-*'))->toBe($this->temporaryFiles)
        ->and(File::exists(storage_path('ssh')))->toBeFalse();
});

it('can validate a public ssh key', function () {
    expect((new ValidateSshPublicKey(getFakeSshPublicKey()))())->toBeTrue();
});

it('can validate a private ssh key', function () {
    expect((new ValidateSshPrivateKey(getFakeSshPrivateKey()))())->toBeTrue();
});

it('can not validate an invalid public ssh key', function () {
    expect((new ValidateSshPublicKey(fake()->uuid()))())->toBeFalse();
});

it('can not validate an invalid private ssh key', function () {
    expect((new ValidateSshPrivateKey(fake()->uuid()))())->toBeFalse();
});

it('can not validate a private ssh key as a public one', function () {
    expect((new ValidateSshPublicKey(getFakeSshPrivateKey()))())->toBeFalse();
});

it('can not validate a passphrase-protected private ssh key as a public one', function () {
    $directory = sys_get_temp_dir().'/'.uniqid('protected-key-', true);

    File::makeDirectory($directory, 0700);

    try {
        Process::run([
            'ssh-keygen', '-q', '-t', 'ed25519', '-N', 'passphrase', '-C', 'test', '-f', $directory.'/key',
        ])->throw();

        expect((new ValidateSshPublicKey(File::get($directory.'/key')))())->toBeFalse();
    } finally {
        File::deleteDirectory($directory);
    }
});

it('lets the exception through when ssh-keygen can not be run', function (string $validator) {
    Process::fake(fn () => throw new RuntimeException('ssh-keygen can not be run'));

    expect(fn () => (new $validator('key-content'))())
        ->toThrow(RuntimeException::class, 'ssh-keygen can not be run');
})->with([
    'public key' => ValidateSshPublicKey::class,
    'private key' => ValidateSshPrivateKey::class,
]);

it('restricts the temporary file to its owner and uses only one per validation', function (string $validator, int $deriveExitCode) {
    $paths = [];
    $permissions = [];

    Process::fake(function (PendingProcess $process) use (&$paths, &$permissions, $deriveExitCode) {
        expect($process->command)->toMatch('/^ssh-keygen -[ly]f \S+$/');

        [, $option, $path] = explode(' ', $process->command);

        clearstatcache(true, $path);
        $paths[$option] = $path;
        $permissions[$option] = fileperms($path) & 0777;

        return Process::result(
            output: 'output',
            exitCode: $option === '-yf' ? $deriveExitCode : 0,
        );
    });

    expect((new $validator('key-content'))())->toBeTrue()
        ->and($permissions)->toBe(['-lf' => 0600, '-yf' => 0600])
        ->and(array_unique($paths))->toHaveCount(1);
})->with([
    'public key' => [ValidateSshPublicKey::class, 1],
    'private key' => [ValidateSshPrivateKey::class, 0],
]);
