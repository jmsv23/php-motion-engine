<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Kit;

/**
 * What a kit offers, for people and for prompts: scene types with their
 * fields and cues, the icon names, transitions and grounds, and optionally a
 * template's slots.
 */
final class Catalog
{
    public function __construct(private readonly Kit $kit)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $scenes = [];
        foreach ($this->kit->scenes->names() as $name) {
            $type = $this->kit->scenes->get($name);
            $scenes[$name] = [
                'doc' => $type->doc,
                'ground' => $type->ground,
                'fields' => $type->fields->fields,
                'cues' => (object) $type->cues,
            ];
        }
        $data = [
            'theme' => $this->kit->theme->name,
            'grounds' => array_keys($this->kit->theme->grounds),
            'transitions' => Theme::TRANSITIONS,
            'icons' => $this->kit->icons->names(),
            'scenes' => $scenes,
        ];
        $t = $this->kit->template;
        if ($t !== null) {
            $data['template'] = [
                'id' => $t->id,
                'label' => $t->label,
                'description' => $t->description,
                'words' => $t->words,
                'slots' => $t->slots,
            ];
        }
        return $data;
    }

    public function toText(): string
    {
        $out = sprintf("Theme: %s (grounds: %s)\n", $this->kit->theme->name, implode(', ', array_keys($this->kit->theme->grounds)));
        $t = $this->kit->template;
        if ($t !== null) {
            $out .= sprintf("\nTemplate %s — %s\n", $t->id, $t->label);
            if ($t->description !== '') {
                $out .= '  ' . $t->description . "\n";
            }
            if ($t->words !== null) {
                $out .= sprintf("  narration: %d–%d words\n", $t->words['min'], $t->words['max']);
            }
            foreach ($t->slots as $slot) {
                $out .= sprintf(
                    "  %-10s %-9s%s%s\n",
                    $slot['id'],
                    $slot['type'],
                    $slot['optional'] ? ' (optional)' : '',
                    $slot['doc'] !== '' ? ' — ' . $slot['doc'] : '',
                );
            }
        }
        $out .= "\nScene types:\n";
        foreach ($this->kit->scenes->names() as $name) {
            $type = $this->kit->scenes->get($name);
            $out .= sprintf("\n%s (ground %s)\n  %s\n", $name, $type->ground, $type->doc);
            $out .= implode("\n", $type->fields->describe('    ')) . "\n";
            if ($type->cues !== []) {
                $out .= '  cues: ' . implode(', ', array_map(static fn (string $k, string $v): string => "$k ($v)", array_keys($type->cues), $type->cues)) . "\n";
            }
        }
        $out .= sprintf("\nTransitions: %s\n", implode(', ', Theme::TRANSITIONS));
        $out .= sprintf("\nIcons (%d): %s\n", count($this->kit->icons->names()), implode(', ', $this->kit->icons->names()));
        return $out;
    }
}
