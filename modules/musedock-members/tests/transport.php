<?php
namespace Screenart\Musedock\Mail;
final class Mailer {
    public static array $sent=[];
    public static function send(string $to,string $subject,string $html,string $text='',?string $from=null,?string $fromName=null,?int $tenant=null,?string $replyTo=null,array $attachments=[]): bool {
        if (!str_ends_with($to,'@example.test')) throw new \RuntimeException('Fixture transport refuses non-synthetic recipient');
        self::$sent[]=compact('to','subject','html','text','tenant','replyTo');return true;
    }
}
