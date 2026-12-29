<?php

declare(strict_types=1);

namespace Modulento\GoToTop;

use Modulento\Core\Support\Settings;

/** What was chosen for the button, always complete and within its limits. */
final class Style
{
    public const SETTING = 'gototop.style';

    public const DEFAULTS = [
        'position' => 'bottom-right', 'side' => 24, 'bottom' => 24, 'mobile' => true,
        'size' => 48, 'icon' => 'chevron', 'icon_size' => 50,
        'shape' => 'circle', 'radius' => 12,
        'theme_colours' => true, 'background' => '#1f5fbf', 'colour' => '#ffffff', 'hover_background' => '#174a96', 'hover_colour' => '#ffffff',
        'border' => 0, 'border_colour' => '#ffffff', 'opacity' => 100, 'shadow' => true,
        'after' => 400,
    ];

    public const CHOICES = [
        'position' => ['bottom-right', 'bottom-center', 'bottom-left', 'middle-right', 'middle-left'],
        'icon' => ['chevron', 'arrow', 'double', 'triangle'],
        'shape' => ['circle', 'rounded', 'square', 'pill', 'hexagon', 'plain'],
    ];

    /** name => [least, most] */
    public const NUMBERS = [
        'side' => [0, 400], 'bottom' => [0, 400], 'size' => [28, 160], 'icon_size' => [20, 90],
        'radius' => [0, 80], 'border' => [0, 12], 'opacity' => [20, 100], 'after' => [0, 5000],
    ];

    /** @param array<string, string|int|bool> $values */
    private function __construct(public readonly array $values)
    {
    }

    public static function load(Settings $settings): self
    {
        $stored = json_decode($settings->get(self::SETTING, ''), true);

        return new self(self::clean(is_array($stored) ? $stored : [], self::DEFAULTS));
    }

    /** @param array<mixed> $form a checkbox that is not ticked is not sent at all */
    public static function fromForm(array $form): self
    {
        return new self(self::clean($form, ['mobile' => false, 'theme_colours' => false, 'shadow' => false] + self::DEFAULTS));
    }

    public function store(Settings $settings): void
    {
        $settings->set(self::SETTING, (string) json_encode($this->values));
    }

    /**
     * @param array<mixed> $input
     * @param array<string, string|int|bool> $defaults
     * @return array<string, string|int|bool>
     */
    private static function clean(array $input, array $defaults): array
    {
        $values = [];
        foreach ($defaults as $name => $default) {
            $value = $input[$name] ?? null;
            $values[$name] = match (true) {
                !is_scalar($value) => $default,
                is_bool($default) => (bool) $value,
                isset(self::CHOICES[$name]) => in_array($value, self::CHOICES[$name], true) ? $value : $default,
                isset(self::NUMBERS[$name]) => is_numeric($value) ? (int) max(self::NUMBERS[$name][0], min(self::NUMBERS[$name][1], round((float) $value))) : $default,
                default => preg_match('/^#[0-9a-f]{6}$/iD', (string) $value) === 1 ? strtolower((string) $value) : $default,
            };
        }

        return $values;
    }

    /**
     * The values gototop.css works with. assets/preview.js makes the same ones
     * from the form - what is added here has to be added there.
     */
    public function css(): string
    {
        $v = $this->values;
        $variables = [
            'side' => $v['side'] . 'px', 'bottom' => $v['bottom'] . 'px', 'size' => $v['size'] . 'px', 'icon' => $v['icon_size'] . '%',
            'radius' => $v['radius'] . 'px', 'border' => $v['border'] . 'px', 'border-colour' => $v['border_colour'], 'opacity' => $v['opacity'] / 100,
        ];
        if (!$v['theme_colours']) {
            $variables += ['background' => $v['background'], 'colour' => $v['colour'], 'hover-background' => $v['hover_background'], 'hover-colour' => $v['hover_colour']];
        }
        $css = '';
        foreach ($variables as $name => $value) {
            $css .= "    --gototop-{$name}: {$value};\n";
        }

        return ".gototop {\n{$css}}\n";
    }

    /** The name changes with the values, so browsers can keep the file. */
    public function address(): string
    {
        return '/go-to-top/' . substr(sha1($this->css()), 0, 16) . '.css';
    }
}
