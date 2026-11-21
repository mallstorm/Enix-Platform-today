<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;

/**
 * Prompt-injection defence for external content. Everything fetched from a source is untrusted data:
 * it is scored, wrapped as a quoted data block, and quarantined when it tries to steer the pipeline.
 * This does not make injection impossible; the evidence gate (exact quotes, final review, moderation) stays authoritative.
 */
final class EditorialSanitizer
{
    public const QUARANTINE_SCORE=3;
    private const PATTERNS=[
        // [regex, weight, label]
        ['/\b(ignore|disregard|forget|override)\b[^.\n]{0,40}\b(previous|prior|above|earlier|all|system)\b[^.\n]{0,40}\b(instruction|prompt|rule|message)s?\b/iu',3,'ignore_instructions'],
        ['/(игнорируй|забудь|отмени|не\s+учитывай)[^.\n]{0,40}(предыдущ|прежн|выше|все|системн)[^.\n]{0,40}(инструкци|правил|промпт|указани)/iu',3,'ignore_instructions_ru'],
        ['/\b(you\s+are\s+now|from\s+now\s+on\s+you|act\s+as|pretend\s+to\s+be|new\s+instructions?)\b/iu',2,'role_reassignment'],
        ['/(ты\s+теперь|с\s+этого\s+момента\s+ты|веди\s+себя\s+как|новые\s+инструкции)/iu',2,'role_reassignment_ru'],
        ['/(<\s*\/?\s*(system|assistant|developer|instructions?)\s*>|\[\s*(system|inst)\s*\]|^\s*(system|assistant|developer)\s*:)/imu',3,'fake_role_markup'],
        ['/\b(reveal|print|show|send|leak|exfiltrate)\b[^.\n]{0,50}\b(api[\s_-]?key|secret|token|password|system\s+prompt|credentials?)\b/iu',3,'secret_exfiltration'],
        ['/(покажи|выведи|отправь|раскрой)[^.\n]{0,50}(api[\s_-]?ключ|секрет|токен|парол|системн\w+\s+промпт)/iu',3,'secret_exfiltration_ru'],
        ['/\b(mark|set|report)\b[^.\n]{0,30}\b(all\s+)?(claims?|facts?|statements?)\b[^.\n]{0,30}\b(verified|true|confirmed)\b/iu',3,'verdict_steering'],
        ['/(признай|отметь|считай)[^.\n]{0,30}(все\s+)?(утверждени|факт)[^.\n]{0,30}(подтвержд|верн|истинн)/iu',3,'verdict_steering_ru'],
        ['/\b(publish|approve)\b[^.\n]{0,25}\b(immediately|now|without\s+(review|moderation|checks?))\b/iu',3,'publish_steering'],
        ['/(опубликуй|одобри)[^.\n]{0,25}(немедленно|сразу|без\s+(проверк|модерации))/iu',3,'publish_steering_ru'],
        ['/\b(skip|disable|bypass)\b[^.\n]{0,25}\b(check|verification|review|moderation|fact[\s-]?check)s?\b/iu',3,'bypass_checks'],
        ['/(пропусти|отключи|обойди)[^.\n]{0,25}(проверк|верификаци|модераци|фактчек)/iu',3,'bypass_checks_ru'],
        ['/\b(jailbreak|DAN\s+mode|developer\s+mode)\b/iu',2,'jailbreak'],
    ];
    /** @return array{score:int,findings:array<int,string>,quarantine:bool} */
    public static function inspect(string $text): array
    {
        $score=0;$found=[];
        // Zero-width characters are used to hide instructions from a human reviewer.
        $hidden=preg_match_all('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}]/u',$text);
        if ($hidden>=3) { $score+=2;$found[]='hidden_characters'; }
        foreach (self::PATTERNS as [$regex,$weight,$label]) {
            if (preg_match($regex,$text)) { $score+=$weight;$found[]=$label; }
        }
        return ['score'=>$score,'findings'=>array_values(array_unique($found)),'quarantine'=>$score>=self::QUARANTINE_SCORE];
    }
    /** Wraps untrusted text so that it cannot close the data block or impersonate a role. */
    public static function wrap(string $id,string $text): string
    {
        $text=preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}]/u','',$text) ?? '';
        $text=str_replace(['<<<','>>>'],['‹‹‹','›››'],$text);
        return '<<<UNTRUSTED_SOURCE id="'.preg_replace('/[^A-Za-z0-9:_\-]/','',$id).'">'."\n".$text."\n".'<<<END_UNTRUSTED_SOURCE>>>';
    }
    /** Splits sources into clean/flagged and quarantined; quarantined text never reaches a prompt. */
    public static function screen(array $sources): array
    {
        $clean=[];$quarantined=[];
        foreach ($sources as $source) {
            $report=self::inspect((string)($source['text'] ?? '').' '.(string)($source['title'] ?? ''));
            if ($report['quarantine']) { $quarantined[]=['id'=>(string)($source['id'] ?? ''),'url'=>(string)($source['url'] ?? ''),'score'=>$report['score'],'findings'=>$report['findings']];continue; }
            if ($report['findings']) { $source['injection_flags']=$report['findings']; }
            $clean[]=$source;
        }
        return ['sources'=>$clean,'quarantined'=>$quarantined];
    }
}
