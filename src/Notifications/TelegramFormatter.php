<?php

declare(strict_types=1);

namespace Faustoff\Contextify\Notifications;

use Monolog\Utils;
use NotificationChannels\Telegram\TelegramMessage;

final class TelegramFormatter
{
    private const LIMIT = 4096;
    private const OMITTED = '[Context omitted]';
    private const TRUNCATED = '[Context truncated; fragment follows]';
    private const STACK = '/^Stack trace:\R(#\d+ .*(?:\R#\d+ .*)*)/m';

    public function log(string $level, string $message, mixed $context, mixed $extraContext): TelegramMessage
    {
        return $this->compose(strtoupper($level) . ': ' . $message, $this->context($context), $extraContext);
    }

    /**
     * Отделяет заголовки всех причин от стеков, возвращая сообщение с общим бюджетом диагностики.
     * Заголовки причин обязательны; кадры каждого стека сокращаются независимо.
     */
    public function exception(string $exception, mixed $extraContext): TelegramMessage
    {
        preg_match_all(self::STACK, $exception, $matches);
        $header = preg_replace(self::STACK, '', $exception);
        $trace = implode("\n\n", array_map(fn (string $stack): string => $this->stack($stack), $matches[1]));

        return $this->compose(trim($header), $trace, $extraContext);
    }

    /**
     * Собирает TelegramMessage, резервируя полный заголовок и Extra context перед диагностикой.
     * Пометки входят в бюджет; переполнение обязательного текста и пометки включает штатное разбиение.
     */
    private function compose(string $header, string $context, mixed $extraContext): TelegramMessage
    {
        $extra = empty($extraContext) ? '' : "\n\nExtra context:\n\n" . $this->encode($extraContext);
        $mandatory = $header . $extra;
        $content = $mandatory;

        if ('' !== $context) {
            $section = "\n\nContext:\n\n" . $context;
            if (mb_strlen($mandatory . $section, 'UTF-8') <= self::LIMIT) {
                $content = $header . $section . $extra;
            } else {
                $marker = "\n\n" . self::TRUNCATED . "\n\n";
                $budget = self::LIMIT - mb_strlen($mandatory . $marker, 'UTF-8');
                $content = $budget > 0
                    ? $header . $marker . mb_substr($context, 0, $budget, 'UTF-8') . $extra
                    : $header . "\n\n" . self::OMITTED . $extra;
            }
        }

        $message = TelegramMessage::create()->content($content)->options([
            'parse_mode' => '',
            'disable_web_page_preview' => true,
        ]);

        return mb_strlen($content, 'UTF-8') > self::LIMIT ? $message->chunk(self::LIMIT) : $message;
    }

    private function encode(mixed $value): string
    {
        return is_string($value)
            ? $value
            : Utils::jsonEncode($value, Utils::DEFAULT_JSON_FLAGS | JSON_PRETTY_PRINT);
    }

    /**
     * Возвращает диагностический текст с сокращёнными стеками без изменения исходных объектов.
     * Сначала сериализует объекты штатным способом, сохраняя представление JsonSerializable и пустых объектов.
     */
    private function context(mixed $value): string
    {
        if (empty($value)) {
            return '';
        }
        if (is_string($value)) {
            return $this->stacks($value);
        }

        $serialized = $this->encode($value);
        $decoded = json_decode($serialized);

        return $this->encode($this->nested($decoded));
    }

    private function nested(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->stacks($value);
        }
        if (is_array($value) || $value instanceof \stdClass) {
            foreach ($value as $key => $item) {
                if (is_array($value)) {
                    $value[$key] = $this->nested($item);
                } else {
                    $value->{$key} = $this->nested($item);
                }
            }
        }

        return $value;
    }

    private function stacks(string $value): string
    {
        return preg_replace_callback(
            self::STACK,
            fn (array $match): string => "Stack trace:\n" . $this->stack($match[1]),
            $value
        );
    }

    /**
     * Возвращает до пяти кадров: первый и ближайшие вызовы приложения, затем остальные при нехватке.
     * Номера и порядок исходные; пропуски между выбранными кадрами и после них отмечаются явно.
     */
    private function stack(string $stack): string
    {
        $frames = preg_split('/\R/', $stack);
        if (count($frames) <= 5) {
            return $stack;
        }

        $selected = [0];
        $app = rtrim(app_path(), '/\\') . DIRECTORY_SEPARATOR;
        foreach ($frames as $index => $frame) {
            if (count($selected) < 5 && 0 !== $index && preg_match('/^#\d+ ' . preg_quote($app, '/') . '/', $frame)) {
                $selected[] = $index;
            }
        }
        foreach (array_keys($frames) as $index) {
            if (count($selected) < 5 && !in_array($index, $selected, true)) {
                $selected[] = $index;
            }
        }
        sort($selected);
        $output = [];
        $previous = -1;
        foreach ($selected as $index) {
            if ($index > $previous + 1) {
                $output[] = '[Stack frames omitted]';
            }
            $output[] = $frames[$index];
            $previous = $index;
        }
        if ($previous < count($frames) - 1) {
            $output[] = '[Stack frames omitted]';
        }

        return implode("\n", $output);
    }
}
