<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\ContactRequest;
use App\Repositories\ErrorLogRepository;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

final class MailService
{
    /**
     * @param array{
     *   host:string,
     *   port:int,
     *   username:string,
     *   password:string,
     *   encryption:string,
     *   from_email:string,
     *   from_name:string,
     *   to:string
     * } $config
     */
    public function __construct(
        private readonly array $config,
        private readonly ErrorLogRepository $errorLogs
    ) {
    }

    /**
     * @param array{sentiment:string,category:string,suggestedReply:string,available:bool} $ai
     */
    public function sendContactEmails(ContactRequest $request, array $ai): bool
    {
        if ($this->config['to'] === '' || $this->config['host'] === '') {
            $this->errorLogs->log('warning', 'SMTP not configured; skipping email send');
            return false;
        }

        try {
            $this->sendOwnerMail($request, $ai);
            $this->sendVisitorCopy($request, $ai);
            return true;
        } catch (Throwable $e) {
            $this->errorLogs->log('error', 'Email send failed: ' . $e->getMessage(), [
                'email' => $request->email,
            ]);
            return false;
        }
    }

    /**
     * @param array{sentiment:string,category:string,suggestedReply:string,available:bool} $ai
     */
    private function sendOwnerMail(ContactRequest $request, array $ai): void
    {
        $mail = $this->makeMailer();
        $mail->addAddress($this->config['to']);
        $mail->Subject = 'Новое обращение с лендинга: ' . $request->name;
        $mail->Body = $this->ownerBody($request, $ai);
        $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $mail->Body));
        $mail->send();
    }

    /**
     * @param array{sentiment:string,category:string,suggestedReply:string,available:bool} $ai
     */
    private function sendVisitorCopy(ContactRequest $request, array $ai): void
    {
        $mail = $this->makeMailer();
        $mail->addAddress($request->email, $request->name);
        $mail->Subject = 'Копия вашего обращения';
        $mail->Body = $this->visitorBody($request, $ai);
        $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $mail->Body));
        $mail->send();
    }

    private function makeMailer(): PHPMailer
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $this->config['host'];
        $mail->Port = $this->config['port'];
        $mail->SMTPAuth = $this->config['username'] !== '';
        $mail->Username = $this->config['username'];
        $mail->Password = $this->config['password'];
        // Avoid hanging the HTTP request when SMTP is unreachable/misconfigured.
        $mail->Timeout = 12;

        $encryption = $this->config['encryption'];
        // Port 465 is implicit TLS (SMTPS). STARTTLS ("tls") on 465 often hangs until proxy 504.
        if ((int) $this->config['port'] === 465 && ($encryption === 'tls' || $encryption === '')) {
            $encryption = 'ssl';
        }

        if ($encryption !== '' && $encryption !== 'none') {
            $mail->SMTPSecure = $encryption;
        }

        $mail->CharSet = 'UTF-8';
        $mail->setFrom($this->config['from_email'], $this->config['from_name']);
        $mail->isHTML(true);

        return $mail;
    }

    /**
     * @param array{sentiment:string,category:string,suggestedReply:string,available:bool} $ai
     */
    private function ownerBody(ContactRequest $request, array $ai): string
    {
        return sprintf(
            '<p><strong>Имя:</strong> %s</p>
            <p><strong>Телефон:</strong> %s</p>
            <p><strong>Email:</strong> %s</p>
            <p><strong>Комментарий:</strong><br>%s</p>
            <hr>
            <p><strong>AI sentiment:</strong> %s</p>
            <p><strong>AI category:</strong> %s</p>
            <p><strong>AI suggested reply:</strong><br>%s</p>
            <p><strong>AI available:</strong> %s</p>',
            htmlspecialchars($request->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($request->phone, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($request->email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            nl2br(htmlspecialchars($request->comment, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
            htmlspecialchars($ai['sentiment'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($ai['category'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            nl2br(htmlspecialchars($ai['suggestedReply'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
            $ai['available'] ? 'yes' : 'no (fallback)'
        );
    }

    /**
     * @param array{sentiment:string,category:string,suggestedReply:string,available:bool} $ai
     */
    private function visitorBody(ContactRequest $request, array $ai): string
    {
        return sprintf(
            '<p>Здравствуйте, %s!</p>
            <p>Мы получили ваше сообщение:</p>
            <blockquote>%s</blockquote>
            <p>%s</p>
            <p>С уважением,<br>%s</p>',
            htmlspecialchars($request->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            nl2br(htmlspecialchars($request->comment, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
            nl2br(htmlspecialchars($ai['suggestedReply'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
            htmlspecialchars($this->config['from_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        );
    }
}
