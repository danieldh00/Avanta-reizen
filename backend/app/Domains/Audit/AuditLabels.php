<?php

namespace App\Domains\Audit;

/**
 * Dutch labels for the audit log screen: per action ('user.blocked' => 'Gebruiker geblokkeerd') and per kind of
 * subject (model class => 'Gebruiker'). Each domain adds its own in its service provider; an action or kind without a
 * label is shown with its technical name, so nothing disappears from the screen.
 */
class AuditLabels
{
    /** @var array<string, string> */
    private array $actions = [];

    /** @var array<string, string> */
    private array $subjects = [];

    /**
     * @param  array<string, string>  $labels  label per action
     */
    public function actions(array $labels): self
    {
        $this->actions = $labels + $this->actions;

        return $this;
    }

    /**
     * @param  class-string  $class  model class as stored in subject_type
     */
    public function subject(string $class, string $label): self
    {
        $this->subjects[$class] = $label;

        return $this;
    }

    public function action(string $action): string
    {
        return $this->actions[$action] ?? $action;
    }

    /**
     * The actions whose label contains the text, upper and lower case alike.
     *
     * @return list<string>
     */
    public function actionsLike(string $text): array
    {
        return array_keys(array_filter($this->actions, fn (string $label): bool => mb_stripos($label, $text) !== false));
    }

    public function subjectLabel(?string $type): ?string
    {
        if ($type === null) {
            return null;
        }

        return $this->subjects[$type] ?? class_basename($type);
    }

    /**
     * All labelled actions, sorted by label (for the filter).
     *
     * @return list<array{value: string, label: string}>
     */
    public function actionChoices(): array
    {
        return $this->choices($this->actions);
    }

    /**
     * All labelled kinds of subject, sorted by label (for the filter).
     *
     * @return list<array{value: string, label: string}>
     */
    public function subjectChoices(): array
    {
        return $this->choices($this->subjects);
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{value: string, label: string}>
     */
    private function choices(array $labels): array
    {
        $choices = [];
        foreach ($labels as $value => $label) {
            $choices[] = ['value' => $value, 'label' => $label];
        }
        usort($choices, fn (array $left, array $right): int => strcmp($left['label'], $right['label']));

        return $choices;
    }
}
