<?php


namespace App\Utils\Attributes;

#[\Attribute]
class FilterMethod
{
    public string $methodName;

    public function __construct(
        private readonly ?string $jsonKey = null
    )
    {
    }

    public function getJsonKey(): string
    {
        return $this->jsonKey ?? $this->methodName;
    }
}