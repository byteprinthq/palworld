<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Support\Facades\Validator;
use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * Where a setting really lives. The usual eggs give some values to the program on its command line, and a helper of theirs writes others into the
 * file at every start; then a change in the file alone is gone after the next start. This finds the variable behind a setting and changes that.
 */
final readonly class Bound
{
    /**
     * @param  array<string, string>  $values  name of a variable => value
     * @param  array<string, EggVariable>  $variables
     */
    private function __construct(private Server $server, private string $startup, private array $values, private array $variables) {}

    public static function of(Server $server): self
    {
        $values = ['SERVER_PORT' => (string) $server->allocation?->port, 'SERVER_IP' => (string) $server->allocation?->ip];
        $variables = [];
        foreach ($server->resolvedVariables() as $variable) {
            $values[$variable->env_variable] = (string) ($variable->server_value ?? $variable->default_value);
            $variables[$variable->env_variable] = $variable;
        }

        return new self($server, (string) $server->startup, $values, $variables);
    }

    /** Whether the egg's helper writes the file at every start. */
    public function helper(): bool
    {
        return stripos($this->startup, 'PalworldServerConfigParser') !== false;
    }

    /** What stands behind an option of the program, with the {{NAMES}} still in it. Null: the option is not given. */
    public static function option(string $startup, string $name): ?string
    {
        return preg_match('/(?:^|\s)-'.preg_quote($name, '/').'(?:=(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']*)))?(?=\s|$)/i', $startup, $part, PREG_UNMATCHED_AS_NULL) === 1
            ? $part[1] ?? $part[2] ?? $part[3] ?? '' : null;
    }

    public function given(string $option): bool
    {
        return self::option($this->startup, $option) !== null;
    }

    /** The text behind a setting on the command line or in a variable; null when only the file decides. */
    private function template(string $setting): ?string
    {
        $option = array_search($setting, Facts::OPTIONS, true);
        $found = $option === false ? null : self::option($this->startup, $option);
        if ($found !== null) {
            return $found;
        }
        $name = Facts::variable($setting);

        return $this->helper() && isset($this->values[$name]) ? '{{'.$name.'}}' : null;
    }

    public function has(string $setting): bool
    {
        return $this->template($setting) !== null;
    }

    public function value(string $setting): ?string
    {
        $template = $this->template($setting);

        return $template === null ? null : (string) preg_replace_callback('/\{\{\s*(\w+)\s*\}\}|\$\{?(\w+)\}?/', fn (array $part): string => $this->values[$part[1] ?: $part[2]] ?? '', $template);
    }

    /** The one variable that decides this value; null when the egg writes a fixed value or puts several together. */
    private function variable(string $setting): ?EggVariable
    {
        return preg_match('/^\{\{\s*(\w+)\s*\}\}$/D', $this->template($setting) ?? '', $part) === 1 ? $this->variables[$part[1]] ?? null : null;
    }

    /** May this person change it? A value the owner of the panel keeps for themselves stays theirs. */
    public function open(string $setting, ?User $user): bool
    {
        if (! $this->has($setting)) {
            return true;
        }
        $variable = $this->variable($setting);

        return $variable !== null && $user !== null && $user->can('startup.update', $this->server) && ($user->root_admin || $variable->user_editable);
    }

    /** What the egg accepts for this value, tried before anything is changed. */
    public function fit(string $setting, string $plain, ?User $user): string
    {
        throw_unless($this->open($setting, $user), new Refused('fixed', 403, ['name' => $setting]));
        $variable = $this->variable($setting);
        // The helper of the egg cuts a text at these signs.
        throw_if($this->helper() && preg_match('/[,()]/', $plain) === 1, new Refused('signs', 422, ['name' => $setting]));
        $ways = match (true) {
            strcasecmp($plain, 'true') === 0 => ['True', 'true', '1'],
            strcasecmp($plain, 'false') === 0 => ['False', 'false', '0'],
            // An egg that asks for whole numbers does not take 32.000000.
            is_numeric($plain) => [$plain, (string) (+$plain)],
            default => [$plain],
        };
        foreach ($ways as $way) {
            if (! Validator::make(['value' => $way], ['value' => $variable->rules])->fails()) {
                return $way;
            }
        }
        throw new Refused('variable', 422, ['name' => $variable->name]);
    }

    public function put(string $setting, string $value): void
    {
        app(UpdatesServerVariable::class)->update($this->server, $this->variable($setting)->id, $value);
    }

    /** A variable that is no setting of the game, "AUTO_UPDATE". */
    public function named(string $name): ?EggVariable
    {
        return $this->variables[$name] ?? null;
    }

    public function said(string $name): ?string
    {
        return $this->values[$name] ?? null;
    }
}
