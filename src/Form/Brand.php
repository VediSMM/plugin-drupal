<?php

declare(strict_types=1);

namespace Drupal\vedismm\Form;

final class Brand
{
    public static function icon(string $modulePath): array
    {
        return [
            '#theme' => 'image',
            '#uri' => $modulePath . '/assets/vedi.png',
            '#alt' => '',
            '#width' => 32,
            '#height' => 32,
        ];
    }
}
