<?php

declare(strict_types=1);

namespace App\Support\Settings;

use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * One registered setting (docs/CONFIGURATION.md §2), built fluently in a module's Schema.
 */
final class SettingDefinition
{
    public const string KEY_FORMAT = '/^[a-z]+(\.[a-z_]+)+$/';

    public private(set) SettingType $type = SettingType::String;

    public private(set) mixed $default = null;

    /** @var list<mixed> */
    public private(set) array $rules = [];

    /** @var list<mixed> */
    public private(set) array $itemRules = [];

    /** A list of whole numbers instead of strings (validated as integers, saved as integers). */
    public private(set) bool $integerItems = false;

    /** @var list<string> */
    public private(set) array $options = [];

    /** The taxonomy whose term names label the options (slugs), in the current locale with English as fallback. */
    public private(set) ?string $optionsTaxonomy = null;

    public private(set) ?string $group = null;

    public private(set) ?string $label = null;

    public private(set) ?string $help = null;

    /** @var list<string> */
    public private(set) array $scopes = [SettingScope::PLATFORM];

    public private(set) ?string $permission = null;

    public private(set) bool $sensitive = false;

    public private(set) bool $public = false;

    public private(set) bool $lockable = false;

    private function __construct(public readonly string $key) {}

    public static function make(string $key): self
    {
        if (preg_match(self::KEY_FORMAT, $key) !== 1) {
            throw new InvalidArgumentException("Setting key [{$key}] must look like module.group.name.");
        }

        return new self($key);
    }

    public function type(SettingType|string $type): self
    {
        $this->type = $type instanceof SettingType ? $type : SettingType::from($type);
        if ($this->type === SettingType::Secret) {
            $this->sensitive(true);
        }

        return $this;
    }

    public function default(mixed $default): self
    {
        $this->default = $default;

        return $this;
    }

    /**
     * @param  list<mixed>  $rules  Laravel validation rules, added after the type's base rules
     */
    public function rules(array $rules): self
    {
        $this->rules = $rules;

        return $this;
    }

    /**
     * @param  list<mixed>  $rules  Laravel validation rules for each item of a list, added after the type's item rules
     */
    public function itemRules(array $rules): self
    {
        $this->itemRules = $rules;

        return $this;
    }

    /**
     * Makes a list setting hold whole numbers: each item is validated as an integer instead of a string.
     */
    public function integerItems(bool $integerItems = true): self
    {
        $this->integerItems = $integerItems;

        return $this;
    }

    /**
     * @param  list<string>  $options  allowed values of a select or multiselect
     */
    public function options(array $options): self
    {
        $this->options = $options;

        return $this;
    }

    /**
     * Labels the options with the names of the taxonomy's terms (Core terms, slug = option). The options themselves
     * stay the declared list, so validation never depends on the database.
     */
    public function optionsFromTerms(string $taxonomy): self
    {
        $this->optionsTaxonomy = $taxonomy;

        return $this;
    }

    public function group(string $group): self
    {
        $this->group = $group;

        return $this;
    }

    /**
     * @param  string  $label  lang key
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * @param  string  $help  help key
     */
    public function help(string $help): self
    {
        $this->help = $help;

        return $this;
    }

    /**
     * @param  list<string>  $scopes  levels the setting can be set at
     */
    public function scopes(array $scopes): self
    {
        $unknown = array_diff($scopes, SettingScope::TYPES);
        if ($scopes === [] || $unknown !== []) {
            throw new InvalidArgumentException("Setting [{$this->key}] scopes must be some of ".implode(', ', SettingScope::TYPES).'.');
        }
        $this->scopes = array_values(array_unique($scopes));

        return $this;
    }

    public function permission(string $permission): self
    {
        $this->permission = $permission;

        return $this;
    }

    /**
     * Sensitive values are encrypted at rest and masked in the audit log, screens and exports.
     */
    public function sensitive(bool $sensitive = true): self
    {
        if ($sensitive && $this->public) {
            throw new InvalidArgumentException("Setting [{$this->key}] cannot be both sensitive and public.");
        }
        $this->sensitive = $sensitive;

        return $this;
    }

    /**
     * Public values are safe to send to the browser.
     */
    public function public(bool $public = true): self
    {
        if ($public && $this->sensitive) {
            throw new InvalidArgumentException("Setting [{$this->key}] cannot be both sensitive and public.");
        }
        $this->public = $public;

        return $this;
    }

    /**
     * A lockable setting can be locked at one level so the levels below cannot change it.
     */
    public function lockable(bool $lockable = true): self
    {
        $this->lockable = $lockable;

        return $this;
    }

    public function allowsScope(string $scopeType): bool
    {
        return in_array($scopeType, $this->scopes, true);
    }

    /**
     * The first part of the key must be one of the given prefixes (the module key, and `brand` for Core).
     *
     * @param  list<string>  $prefixes
     */
    public function assertPrefix(array $prefixes): void
    {
        $prefix = explode('.', $this->key, 2)[0];
        if (! in_array($prefix, $prefixes, true)) {
            throw new InvalidArgumentException("Setting [{$this->key}] must start with [".implode('.] or [', $prefixes).'.].');
        }
    }

    /**
     * Validation rules for a submitted value, keyed `value` (and `value.*` for list items).
     *
     * @return array<string, list<mixed>>
     */
    public function validationRules(): array
    {
        $presence = match (true) {
            $this->default === null => 'nullable',
            $this->type->isScalar() => 'required',
            default => 'present',
        };

        $value = [$presence, ...$this->type->baseRules(), ...$this->rules];
        $items = [...($this->integerItems ? ['integer'] : $this->type->itemRules()), ...$this->itemRules];

        if ($this->options !== []) {
            if ($this->type === SettingType::MultiSelect) {
                $items[] = Rule::in($this->options);
            } else {
                $value[] = Rule::in($this->options);
            }
        }

        return $items === [] ? ['value' => $value] : ['value' => $value, 'value.*' => $items];
    }
}
