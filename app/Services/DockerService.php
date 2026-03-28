<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;

class DockerService
{
    public function run(string $command, int $timeout = 30): array
    {
        $result = Process::timeout($timeout)->run($command);
        return [
            'success' => $result->successful(),
            'output'  => trim($result->output()),
            'error'   => trim($result->errorOutput()),
        ];
    }

    public function exec(string $container, string $command, int $timeout = 30): array
    {
        return $this->run("docker exec {$container} {$command}", $timeout);
    }

    public function composeUp(string $composePath, int $timeout = 120): array
    {
        $wpRoot = config('wordpress.root');
        return $this->run(
            "docker compose -f {$composePath} --env-file {$wpRoot}/.env up -d",
            $timeout
        );
    }

    public function composeDown(string $composePath, int $timeout = 60): array
    {
        $wpRoot = config('wordpress.root');
        return $this->run(
            "docker compose -f {$composePath} --env-file {$wpRoot}/.env down",
            $timeout
        );
    }

    public function containerStatus(string $containerName): string
    {
        $result = $this->run(
            "docker inspect --format='{{.State.Status}}' {$containerName} 2>/dev/null"
        );
        return $result['success'] ? trim($result['output'], "'") : 'not found';
    }

    public function isRunning(string $containerName): bool
    {
        return $this->containerStatus($containerName) === 'running';
    }
}
