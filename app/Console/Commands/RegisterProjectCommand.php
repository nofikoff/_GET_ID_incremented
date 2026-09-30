<?php

namespace App\Console\Commands;

use App\Actions\Registry\RegisterProject;
use App\Console\Commands\Concerns\WaitsForStartMark;
use App\Domain\Sequence\Exceptions\DomainRejection;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Hidden;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The process entry point of the self-registration race (tests/Concurrency, specs/005-self-register-project/research.md R9),
 * started like getid:issue at a shared `--at` mark.
 */
#[Signature('getid:register
    {user : Id of the registering user}
    {origin : Repository origin}
    {--type=* : Key type and last taken number as CODE:SEED}
    {--at= : Unix time in milliseconds to wait for before registering}')]
#[Description('Register a project and print the outcome as JSON')]
#[Hidden]
final class RegisterProjectCommand extends Command
{
    use WaitsForStartMark;

    public function handle(RegisterProject $registerProject): int
    {
        $user = User::query()->findOrFail($this->argument('user'));
        $types = array_map(function (string $type): array {
            [$code, $seed] = explode(':', $type, 2) + [1 => '0'];

            return ['code' => $code, 'seed_sequence' => (int) $seed];
        }, array_values((array) $this->option('type')));

        $waitedMs = $this->waitForStartMark();
        if ($waitedMs === null) {
            return self::INVALID;
        }

        try {
            $registration = $registerProject($user, (string) $this->argument('origin'), null, null, $types);
        } catch (DomainRejection $rejection) {
            $this->error("{$rejection->errorCode()}: {$rejection->getMessage()}");

            return self::FAILURE;
        }

        $this->output->writeln(json_encode([
            'project_key' => $registration->resolution->projectKey,
            'is_new' => $registration->isNew,
            'waited_ms' => $waitedMs,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
