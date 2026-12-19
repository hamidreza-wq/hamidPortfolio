<?php

namespace App\Console\Commands;

use App\Models\AdminSetting;
use App\Services\Alerts;
use Illuminate\Console\Command;

/** Emails administrators when a new version of the website goes live, with that version's changelog entry. */
class AnnounceVersion extends Command
{
    protected $signature = 'portfolio:announce-version {--version-file= : VERSION file (default: the release root)} {--changelog= : CHANGELOG.md (default: the release root)}';

    protected $description = 'Raise a "Website updated" alert when the deployed VERSION changes.';

    private const SETTING = 'deployed_version';

    public function handle(Alerts $alerts): int
    {
        $file = $this->option('version-file') ?: base_path('../VERSION');
        $version = is_readable($file) ? trim((string) strtok((string) file_get_contents($file), "\n")) : '';
        if (preg_match('/^\d+\.\d+\.\d+[\w.-]*$/', $version) !== 1) {
            return self::SUCCESS;
        }
        $previous = AdminSetting::value(self::SETTING);
        if ($previous === $version) {
            return self::SUCCESS;
        }
        AdminSetting::put(self::SETTING, $version);
        if ($previous === null) {
            return self::SUCCESS; // First run: remember the version without announcing it.
        }
        $alerts->siteUpdated($version, $previous, $this->changes($version));
        $this->line("Announced {$previous} → {$version}.");

        return self::SUCCESS;
    }

    /** This version's CHANGELOG entry as one line of plain text. */
    private function changes(string $version): string
    {
        $file = $this->option('changelog') ?: base_path('../CHANGELOG.md');
        if (! is_readable($file)
            || preg_match('/^## '.preg_quote($version, '/').'\b[^\n]*\n(.*?)(?=^## |\z)/ms', (string) file_get_contents($file), $match) !== 1) {
            return '';
        }
        $text = preg_replace(['/^#+\s*(.*)$/m', '/`/', '/\*\*/', '/\s+/'], ['$1:', '', '', ' '], $match[1]) ?? '';

        return mb_strimwidth(trim(str_replace('::', ':', $text)), 0, 800, '…');
    }
}
