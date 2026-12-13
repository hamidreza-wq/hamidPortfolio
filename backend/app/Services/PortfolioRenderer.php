<?php

namespace App\Services;

use App\Models\PortfolioSection;
use App\Models\PortfolioSetting;
use DOMDocument;
use DOMElement;
use DOMXPath;

class PortfolioRenderer
{
    /** The five theme colours and the CSS custom properties styles.css reads them from. */
    public const COLOR_PROPERTIES = [
        '--night' => 'color_background',
        '--ink' => 'color_foreground',
        '--violet' => 'color_primary',
        '--accent' => 'color_accent',
        '--cyan' => 'color_cyan',
    ];

    public function render(string $html, array $payload): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
            foreach (iterator_to_array($document->childNodes) as $node) {
                if ($node->nodeType === XML_PI_NODE) {
                    $document->removeChild($node);
                }
            }
            $xpath = new DOMXPath($document);
            $sectionKeys = array_column($payload['sections'], 'key');
            foreach (PortfolioSection::BUILT_IN_KEYS as $key) {
                if (! in_array($key, $sectionKeys, true)) {
                    $element = $document->getElementById($key);
                    $element?->parentNode?->removeChild($element);
                }
            }
            if (! in_array('home', $sectionKeys, true)) {
                foreach (iterator_to_array($xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," intro-strip ")]')) as $strip) {
                    $strip->parentNode->removeChild($strip);
                }
            }
            foreach (iterator_to_array($xpath->query('//a[starts-with(@href,"#")]')) as $link) {
                $target = substr($link->getAttribute('href'), 1);
                if (! in_array($target, PortfolioSection::BUILT_IN_KEYS, true) || in_array($target, $sectionKeys, true)) {
                    continue;
                }
                if ($target === 'home') {
                    $link->setAttribute('href', '#main');
                } else {
                    $link->parentNode->removeChild($link);
                }
            }
            $values = [
                'profile.name' => $payload['profile']['name'],
                'profile.title' => $payload['profile']['title'],
                'profile.footer' => $payload['settings']['footer_text'] ?? '',
            ];
            foreach ($payload['sections'] as $section) {
                foreach (['title', 'subtitle', 'body'] as $field) {
                    $values['section.'.$section['key'].'.'.$field] = $section[$field] ?? '';
                }
                if ($section['key'] === 'home') {
                    $values['section.home.body'] = preg_replace('/^I[\'’]m [^—\\r\\n]{1,120}\\s*—\\s*/u', '', $section['body'] ?? '');
                }
            }
            foreach ($xpath->query('//*[@data-managed]') as $node) {
                $key = $node->getAttribute('data-managed');
                if (isset($values[$key])) {
                    $copy = $node->cloneNode(true);
                    foreach (iterator_to_array($copy->getElementsByTagName('br')) as $break) {
                        $break->parentNode->replaceChild($document->createTextNode(' '), $break);
                    }
                    if (preg_replace('/\\s+/u', ' ', trim($copy->textContent)) === preg_replace('/\\s+/u', ' ', trim($values[$key]))) {
                        continue;
                    }
                    $node->textContent = $values[$key];
                    if ($key === 'section.home.title' && preg_match('/^(.*\\s)(\\S+)$/us', $values[$key], $parts)) {
                        $node->textContent = $parts[1];
                        $accent = $document->createElement('span');
                        $accent->setAttribute('class', 'gradient-text');
                        $accent->textContent = $parts[2];
                        $node->appendChild($accent);
                    }
                }
            }
            foreach ($xpath->query('//*[@data-managed-href="profile.github"]') as $node) {
                $node->setAttribute('href', $payload['profile']['github']);
            }
            $repositories = $this->githubRepositoriesUrl((string) $payload['profile']['github']);
            if ($repositories !== null) {
                foreach ($xpath->query('//*[@data-managed-href="profile.github.repositories"]') as $node) {
                    $node->setAttribute('href', $repositories);
                }
            }
            $name = trim((string) $payload['profile']['name']);
            if ($name !== '') {
                foreach ($xpath->query('//*[@data-managed-initial="profile.name"]') as $node) {
                    $node->textContent = mb_strtoupper(mb_substr($name, 0, 1));
                }
            }
            $grid = $document->getElementById('project-grid');
            if ($grid) {
                $this->replaceHtml($document, $grid, view('portfolio.project-links', ['projects' => $payload['projects']])->render());
            }
            $main = $document->getElementById('main');
            $nav = $document->getElementById('primary-navigation');
            if ($main && $nav) {
                $this->replaceHtml($document, $nav, '');
                $this->appendHtml($document, $main, view('portfolio.sections', ['sections' => $payload['sections']])->render());
                $strip = $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," intro-strip ")]')->item(0);
                foreach ($payload['sections'] as $section) {
                    $element = $document->getElementById($section['key']);
                    if (! $element) {
                        continue;
                    }
                    if (! $section['is_visible']) {
                        $element->setAttribute('hidden', '');
                    }
                    $spacingScale = $payload['theme']['section_spacing'] / 140;
                    $style = 'padding-top:'.round($section['spacing_top'] * $spacingScale).'px;padding-bottom:'.round($section['spacing_bottom'] * $spacingScale).'px;';
                    if ($section['background']) {
                        $style .= 'background-image:url("'.e($section['background']['url']).'");background-size:cover;background-position:center;';
                    }
                    $element->setAttribute('style', $style);
                    $element->setAttribute('data-background-effect', $section['background_effect']);
                    if ($section['image'] && in_array($section['key'], PortfolioSection::BUILT_IN_KEYS, true)) {
                        $image = $document->createElement('img');
                        $image->setAttribute('class', 'section-image');
                        $image->setAttribute('data-section-image', '');
                        $image->setAttribute('src', $section['image']['url']);
                        $image->setAttribute('alt', $section['image']['alt']);
                        if (! empty($section['image']['width']) && ! empty($section['image']['height'])) {
                            // Reserves the image's space before it loads (no layout shift).
                            $image->setAttribute('width', (string) $section['image']['width']);
                            $image->setAttribute('height', (string) $section['image']['height']);
                            $image->setAttribute('style', 'height:auto');
                        }
                        $image->setAttribute('loading', 'lazy');
                        $image->setAttribute('decoding', 'async');
                        $element->appendChild($image);
                    }
                    $main->appendChild($element);
                    if ($section['key'] === 'home' && $strip) {
                        if (! $section['is_visible']) {
                            $strip->setAttribute('hidden', '');
                        }
                        $main->appendChild($strip);
                    }
                    if ($section['is_visible'] && $section['show_in_navigation'] && ($payload['menus']['header'] ?? null) === null) {
                        $link = $document->createElement('a');
                        $link->setAttribute('href', '#'.$section['key']);
                        $link->textContent = $section['label'];
                        $nav->appendChild($link);
                    }
                }
            }
            // Custom header menu and footer menu (managed on the Menus page).
            $menuLink = function (array $item, string $class) use ($document) {
                $anchor = $document->createElement('a');
                if ($class !== '') {
                    $anchor->setAttribute('class', $class);
                }
                $anchor->setAttribute('data-menu', '');
                $anchor->setAttribute('href', $item['href']);
                if ($item['new_tab']) {
                    $anchor->setAttribute('target', '_blank');
                    $anchor->setAttribute('rel', 'noopener noreferrer');
                }
                $anchor->textContent = $item['label'];

                return $anchor;
            };
            $headerNav = $document->getElementById('primary-navigation');
            if (is_array($payload['menus']['header'] ?? null) && $headerNav) {
                $this->replaceHtml($document, $headerNav, '');
                foreach ($payload['menus']['header'] as $item) {
                    $headerNav->appendChild($menuLink($item, $item['button'] ? 'nav-contact' : ''));
                }
            }
            $footerMenu = $payload['menus']['footer'] ?? [];
            $privacyLink = $xpath->query('//footer//*[contains(concat(" ",normalize-space(@class)," ")," privacy-link ")]')->item(0);
            if ($footerMenu && $privacyLink) {
                $list = $document->createElement('nav');
                $list->setAttribute('class', 'footer-menu');
                $list->setAttribute('data-menu', '');
                $list->setAttribute('aria-label', 'Footer');
                foreach ($footerMenu as $item) {
                    $list->appendChild($menuLink($item, ''));
                }
                $privacyLink->parentNode->insertBefore($list, $privacyLink);
            }
            // Social links in the header menu and footer, so they work without JavaScript.
            $social = $payload['social'] ?? [];
            $socialLink = function (array $item, string $class) use ($document) {
                $anchor = $document->createElement('a');
                if ($class !== '') {
                    $anchor->setAttribute('class', $class);
                }
                $anchor->setAttribute('data-social', '');
                $anchor->setAttribute('href', $item['url']);
                $anchor->setAttribute('target', '_blank');
                $anchor->setAttribute('rel', 'me noopener noreferrer');
                $anchor->textContent = $item['label'];

                return $anchor;
            };
            $nav = $document->getElementById('primary-navigation');
            foreach (array_filter($social, fn ($item) => $item['header']) as $item) {
                $nav?->appendChild($socialLink($item, 'nav-social'));
            }
            $footerItems = array_filter($social, fn ($item) => $item['footer']);
            $privacy = $xpath->query('//footer//*[contains(concat(" ",normalize-space(@class)," ")," privacy-link ")]')->item(0);
            if ($footerItems && $privacy) {
                $list = $document->createElement('nav');
                $list->setAttribute('class', 'footer-social');
                $list->setAttribute('data-social', '');
                $list->setAttribute('aria-label', 'Social profiles');
                foreach ($footerItems as $item) {
                    $list->appendChild($socialLink($item, ''));
                }
                $privacy->parentNode->insertBefore($list, $privacy);
            }
            $craft = $document->getElementById('craft-groups');
            if ($craft) {
                $this->replaceHtml($document, $craft, view('portfolio.skills', ['craft' => $payload['craft']])->render());
            }

            return $document->saveHTML();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * The theme as attributes for the <html> tag, so pages are themed before any JavaScript runs.
     * styles.css derives every other colour token from the five colours set here; data-scheme
     * switches its text ramp to dark-on-light settings. app.mjs sets the same values.
     */
    public function themeAttributes(?PortfolioSetting $settings = null): string
    {
        $settings ??= PortfolioSetting::query()->find(1);
        if (! $settings) {
            return '';
        }
        $properties = [];
        foreach (self::COLOR_PROPERTIES as $property => $field) {
            $value = (string) $settings->getAttribute($field);
            if (preg_match('/^#[0-9a-f]{6}$/i', $value)) {
                $properties[] = $property.':'.strtolower($value);
            }
        }
        foreach (['--sans' => 'font_body', '--heading' => 'font_heading'] as $property => $field) {
            $value = (string) $settings->getAttribute($field);
            if (preg_match('/^[\w ,_-]{1,60}$/', $value)) {
                $properties[] = $property.':'.$value.', system-ui, sans-serif';
            }
        }
        foreach (['--content-width' => ['max_width', 720, 1600], '--section-spacing' => ['section_spacing', 48, 240], '--card-radius' => ['border_radius', 0, 32]] as $property => [$field, $min, $max]) {
            if (is_numeric($settings->getAttribute($field))) {
                $properties[] = $property.':'.min($max, max($min, (int) $settings->getAttribute($field))).'px';
            }
        }
        $attributes = ' style="'.e(implode(';', $properties)).'"';
        if (self::colorScheme((string) $settings->color_background) === 'light') {
            $attributes .= ' data-scheme="light"';
        }

        return $attributes;
    }

    /** "light" when a background needs dark text (WCAG relative luminance above 0.4). Must match app.mjs. */
    public static function colorScheme(string $background): string
    {
        if (! preg_match('/^#[0-9a-f]{6}$/i', $background)) {
            return 'dark';
        }
        $channels = array_map(function (string $pair) {
            $channel = hexdec($pair) / 255;

            return $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($background, 1), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2] > 0.4 ? 'light' : 'dark';
    }

    public function githubRepositoriesUrl(string $profileUrl): ?string
    {
        $parts = parse_url($profileUrl);
        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || strtolower($parts['host'] ?? '') !== 'github.com'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }

        return 'https://github.com'.($parts['path'] ?? '/').'?tab=repositories';
    }

    private function replaceHtml(DOMDocument $document, DOMElement $element, string $html): void
    {
        while ($element->firstChild) {
            $element->removeChild($element->firstChild);
        }
        $this->appendHtml($document, $element, $html);
    }

    private function appendHtml(DOMDocument $document, DOMElement $element, string $html): void
    {
        if ($html === '') {
            return;
        }
        $fragment = new DOMDocument('1.0', 'UTF-8');
        $fragment->loadHTML('<?xml encoding="UTF-8"><div id="fragment-root">'.$html.'</div>', LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        foreach (iterator_to_array($fragment->getElementById('fragment-root')->childNodes) as $node) {
            $element->appendChild($document->importNode($node, true));
        }
    }
}
