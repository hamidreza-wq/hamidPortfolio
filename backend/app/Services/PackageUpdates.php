<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Finds newer releases of the packages the site itself asks for (backend composer.json and package.json; not their
 * own dependencies) by asking Packagist and the npm registry. Only package names are sent. Security problems are
 * found separately by the OSV check (VulnerabilityCheck).
 */
class PackageUpdates
{
    /**
     * @return array{checked: int, updates: list<array{ecosystem: string, name: string, installed: string, latest: string, kind: string, dev: bool}>, failed: list<string>}
     */
    public function check(?string $backend = null, ?string $frontend = null): array
    {
        $backend ??= base_path();
        $frontend ??= base_path();
        $packages = [...$this->composer($backend), ...$this->npm($frontend)];

        $updates = [];
        $failed = [];
        foreach ($packages as $package) {
            $latest = $this->latest($package['ecosystem'], $package['name']);
            if ($latest === null) {
                $failed[] = $package['name'];

                continue;
            }
            if (version_compare($latest, $package['installed'], '>')) {
                $updates[] = $package + ['latest' => $latest, 'kind' => self::kind($package['installed'], $latest)];
            }
        }
        // Bigger updates first, then by name.
        usort($updates, fn (array $a, array $b): int => [array_search($a['kind'], ['major', 'minor', 'patch'], true), $a['name']]
            <=> [array_search($b['kind'], ['major', 'minor', 'patch'], true), $b['name']]);

        return ['checked' => count($packages), 'updates' => $updates, 'failed' => $failed];
    }

    /** major: may need code changes (for 0.x versions a minor step counts, as those break too); minor: new features; patch: fixes. */
    public static function kind(string $installed, string $latest): string
    {
        [$a1, $a2] = array_map('intval', explode('.', $installed) + [0, 0]);
        [$b1, $b2] = array_map('intval', explode('.', $latest) + [0, 0]);
        if ($b1 !== $a1 || ($a1 === 0 && $b2 !== $a2)) {
            return 'major';
        }

        return $b2 !== $a2 ? 'minor' : 'patch';
    }

    /** @return list<array{ecosystem: string, name: string, installed: string, dev: bool}> */
    private function composer(string $dir): array
    {
        $manifest = $this->json("{$dir}/composer.json");
        $lock = $this->json("{$dir}/composer.lock");
        $installed = [];
        foreach ([...($lock['packages'] ?? []), ...($lock['packages-dev'] ?? [])] as $package) {
            if (is_array($package) && is_string($package['name'] ?? null) && is_string($package['version'] ?? null)) {
                $installed[strtolower($package['name'])] = ltrim($package['version'], 'v');
            }
        }

        return $this->direct('composer', $manifest['require'] ?? [], $manifest['require-dev'] ?? [], $installed,
            fn (string $name): bool => str_contains($name, '/'));
    }

    /** @return list<array{ecosystem: string, name: string, installed: string, dev: bool}> */
    private function npm(string $dir): array
    {
        $manifest = $this->json("{$dir}/package.json");
        $lock = $this->json("{$dir}/package-lock.json");
        $installed = [];
        foreach ($lock['packages'] ?? [] as $key => $package) {
            if (is_string($key) && str_starts_with($key, 'node_modules/') && ! str_contains(substr($key, 13), 'node_modules/')
                && is_array($package) && is_string($package['version'] ?? null)) {
                $installed[strtolower(substr($key, 13))] = $package['version'];
            }
        }

        return $this->direct('npm', $manifest['dependencies'] ?? [], $manifest['devDependencies'] ?? [], $installed,
            fn (string $name): bool => preg_match('/^(@[a-z0-9._-]+\/)?[a-z0-9._-]+$/', $name) === 1);
    }

    /**
     * @param  array<string, string>  $installed
     * @return list<array{ecosystem: string, name: string, installed: string, dev: bool}>
     */
    private function direct(string $ecosystem, mixed $require, mixed $requireDev, array $installed, callable $valid): array
    {
        $packages = [];
        foreach ([[$require, false], [$requireDev, true]] as [$list, $dev]) {
            foreach (is_array($list) ? array_keys($list) : [] as $name) {
                $name = strtolower((string) $name);
                $version = $installed[$name] ?? null;
                if ($valid($name) && $version !== null && preg_match('/^\d+\.\d+\.\d+$/', $version) === 1) {
                    $packages[] = ['ecosystem' => $ecosystem, 'name' => $name, 'installed' => $version, 'dev' => $dev];
                }
            }
        }

        return $packages;
    }

    /** The newest stable release, or null when the registry could not be read. */
    private function latest(string $ecosystem, string $name): ?string
    {
        try {
            if ($ecosystem === 'npm') {
                $version = Http::acceptJson()->timeout(15)->retry(2, 500, throw: false)
                    ->get('https://registry.npmjs.org/'.str_replace('%40', '@', rawurlencode($name)).'/latest')->json('version');

                return is_string($version) && preg_match('/^\d+\.\d+\.\d+$/', $version) === 1 ? $version : null;
            }
            $versions = Http::acceptJson()->timeout(20)->retry(2, 500, throw: false)
                ->get("https://repo.packagist.org/p2/{$name}.json")->json("packages.{$name}");
            $stable = collect(is_array($versions) ? $versions : [])
                ->map(fn ($entry): string => ltrim((string) (is_array($entry) ? ($entry['version'] ?? '') : ''), 'v'))
                ->filter(fn (string $version): bool => preg_match('/^\d+\.\d+\.\d+$/', $version) === 1)
                ->sort(fn (string $a, string $b): int => version_compare($b, $a))
                ->first();

            return is_string($stable) ? $stable : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    private function json(string $path): array
    {
        $data = is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($data) ? $data : [];
    }
}
