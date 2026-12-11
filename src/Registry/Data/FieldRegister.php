<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry\Data;

use Upmind\ProvisionBase\Registry\Metadata\Field;
use Upmind\ProvisionBase\Registry\Metadata\Label;

/**
 * Register for one field of a data set.
 */
final class FieldRegister
{
    /**
     * @param string $name Field name
     * @param Field|null $metadata Field metadata, if the data set declares it
     * @param list<array{value: string, label: string}>|null $options Values that the field accepts, if it has a fixed list
     */
    public function __construct(
        private readonly string $name,
        private readonly ?Field $metadata = null,
        private readonly ?array $options = null,
    ) {
    }

    /**
     * Get the field name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Get the field metadata, if the data set declares it.
     */
    public function getMetadata(): ?Field
    {
        return $this->metadata;
    }

    /**
     * Get the display label. The field name gives the default.
     */
    public function getLabel(): string
    {
        return $this->metadata?->label ?? Label::fromIdentifier($this->name);
    }

    /**
     * Get the description, if any.
     */
    public function getDescription(): ?string
    {
        return $this->metadata?->description;
    }

    /**
     * Get the values that the field accepts, each with a label, if the field
     * has a fixed list. For an array field, the values that each item accepts.
     *
     * @return list<array{value: string, label: string}>|null
     */
    public function getOptions(): ?array
    {
        return $this->options;
    }

    /**
     * Determine whether the value identifies the service.
     */
    public function isIdentifier(): bool
    {
        return $this->metadata?->identifier ?? false;
    }

    /**
     * Determine whether the value is sensitive, e.g., a password, key or auth code.
     */
    public function isSensitive(): bool
    {
        return $this->metadata?->sensitive ?? false;
    }

    public function __toString()
    {
        return $this->name;
    }
}
