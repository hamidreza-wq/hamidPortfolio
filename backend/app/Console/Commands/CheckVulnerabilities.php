<?php

namespace App\Console\Commands;

use App\Services\VulnerabilityCheck;
use Illuminate\Console\Command;
use Throwable;

class CheckVulnerabilities extends Command
{
    protected $signature = 'portfolio:vulnerability-check';

    protected $description = 'Check installed Composer and npm packages against the OSV vulnerability database and alert on advisories.';

    public function handle(VulnerabilityCheck $check): int
    {
        try {
            $result = $check->run();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info('Checked '.$result['packages'].' package(s); '.count($result['advisories']).' advisory(ies) found.');

        return self::SUCCESS;
    }
}
