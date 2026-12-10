<?php
declare(strict_types=1);

function sendAppMail(string $to, string $subject, string $body): bool
{
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $headers .= "From: Agenda <" . (getenv('MAIL_FROM') ?: 'no-reply@localhost') . ">\r\n";

    $sent = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
    if (!$sent) {
        error_log("[AGENDA] Falha ao enviar e-mail para {$to}: {$subject}");
    }
    return $sent;
}
