<?php

declare(strict_types=1);

namespace Sillbeam\Core\Tests\Support;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Helper;

final class ConsoleOutput
{
    public static function joinWrappedLines(string $output): string
    {
        return preg_replace('/\R\h*/', '', Helper::removeDecoration(new OutputFormatter(), $output)) ?? '';
    }
}
