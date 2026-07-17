<?php

declare(strict_types=1);

namespace App\Validators;

use App\DTO\ContactRequest;
use App\Exceptions\ValidationException;

final class ContactValidator
{
    public function validate(ContactRequest $request): void
    {
        $errors = [];

        if ($request->name === '') {
            $errors['name'] = 'Укажите имя.';
        } elseif (mb_strlen($request->name) < 2) {
            $errors['name'] = 'Имя слишком короткое (минимум 2 символа).';
        } elseif (mb_strlen($request->name) > 120) {
            $errors['name'] = 'Имя слишком длинное (максимум 120 символов).';
        }

        if ($request->phone === '') {
            $errors['phone'] = 'Укажите телефон.';
        } elseif (!preg_match('/^\+7\(\d{3}\)\d{7}$/', $request->phone)) {
            $errors['phone'] = 'Введите телефон в формате +7(951)1234567.';
        }

        if ($request->email === '') {
            $errors['email'] = 'Укажите email.';
        } elseif (!filter_var($request->email, FILTER_VALIDATE_EMAIL) || mb_strlen($request->email) > 190) {
            $errors['email'] = 'Введите корректный email.';
        }

        if ($request->comment === '') {
            $errors['comment'] = 'Напишите комментарий.';
        } elseif (mb_strlen($request->comment) < 5) {
            $errors['comment'] = 'Комментарий слишком короткий (минимум 5 символов).';
        } elseif (mb_strlen($request->comment) > 5000) {
            $errors['comment'] = 'Комментарий слишком длинный (максимум 5000 символов).';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }
}
