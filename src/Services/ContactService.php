<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\ContactRequest;
use App\Repositories\ContactRepository;
use App\Repositories\RateLimitRepository;
use App\Validators\ContactValidator;

final class ContactService
{
    public function __construct(
        private readonly ContactValidator $validator,
        private readonly RateLimitRepository $rateLimits,
        private readonly AiAnalysisService $ai,
        private readonly MailService $mail,
        private readonly ContactRepository $contacts
    ) {
    }

    /**
     * @return array{
     *   message: string,
     *   id: int,
     *   ai: array{sentiment:string,category:string,suggestedReply:string},
     *   aiAvailable: bool,
     *   emailSent: bool
     * }
     */
    public function submit(ContactRequest $request): array
    {
        $this->validator->validate($request);
        $this->rateLimits->hitOrFail($request->ip !== '' ? $request->ip : 'unknown');

        $ai = $this->ai->analyze($request->name, $request->comment);
        $emailSent = $this->mail->sendContactEmails($request, $ai);

        $id = $this->contacts->create([
            'name' => $request->name,
            'phone' => $request->phone,
            'email' => $request->email,
            'comment' => $request->comment,
            'sentiment' => $ai['sentiment'],
            'category' => $ai['category'],
            'suggested_reply' => $ai['suggestedReply'],
            'ai_available' => $ai['available'],
            'email_sent' => $emailSent,
            'ip' => $request->ip,
        ]);

        return [
            'message' => 'Contact request accepted',
            'id' => $id,
            'ai' => [
                'sentiment' => $ai['sentiment'],
                'category' => $ai['category'],
                'suggestedReply' => $ai['suggestedReply'],
            ],
            'aiAvailable' => $ai['available'],
            'emailSent' => $emailSent,
        ];
    }
}
