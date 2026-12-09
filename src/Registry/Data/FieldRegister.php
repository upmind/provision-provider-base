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
     */
    public function __construct(
        private readonly string $name,
        private readonly ?Field $metadata = null,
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
     * Determine whether the value identifies the service.
     */
    public function isIdentifier(): bool
    {
        return $this->metadata?->identifier ?? false;
    }

    public function __toString()
    {
        return $this->name;
    }
}
