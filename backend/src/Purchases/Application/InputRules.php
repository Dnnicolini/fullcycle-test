<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final class InputRules
{
    public const MAX_CENTS = 1_000_000_000;
    public const MAX_QUANTITY = 100_000;

    public static function text(mixed $value, string $field, int $maxLength): string
    {
        if (!is_string($value) || preg_match('/[\p{Cc}\p{Cf}]/u', $value) === 1) {
            throw InputProblem::field($field, 'Informe um texto válido.');
        }

        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $maxLength) {
            throw InputProblem::field($field, sprintf('Informe de 1 a %d caracteres.', $maxLength));
        }

        return $value;
    }

    public static function integer(mixed $value, string $field, int $minimum, int $maximum): int
    {
        if (!is_int($value) || $value < $minimum || $value > $maximum) {
            throw InputProblem::field($field, sprintf('Informe um número inteiro entre %d e %d.', $minimum, $maximum));
        }

        return $value;
    }

    public static function email(mixed $value, string $field): string
    {
        $email = strtolower(self::text($value, $field, 254));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw InputProblem::field($field, 'Informe um e-mail válido.');
        }

        return $email;
    }

    public static function cpf(mixed $value, string $field): string
    {
        if (!is_string($value) || preg_match('/^(?:[0-9]{11}|[0-9]{3}\.[0-9]{3}\.[0-9]{3}-[0-9]{2})$/D', trim($value)) !== 1) {
            throw InputProblem::field($field, 'Informe um CPF válido.');
        }

        $cpf = str_replace(['.', '-'], '', trim($value));
        if ($cpf === str_repeat($cpf[0], 11)) {
            throw InputProblem::field($field, 'Informe um CPF válido.');
        }

        for ($length = 9; $length < 11; ++$length) {
            $sum = 0;
            for ($position = 0; $position < $length; ++$position) {
                $sum += (int) $cpf[$position] * ($length + 1 - $position);
            }

            if ((int) $cpf[$length] !== ($sum * 10 % 11) % 10) {
                throw InputProblem::field($field, 'Informe um CPF válido.');
            }
        }

        return $cpf;
    }
}
