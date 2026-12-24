<?php

namespace App\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Sign-ins and alerts for the cab app at /ride: the vendor and the staff who ride.
 *
 * Separate from the CRM on purpose. The CRM blocks phones, signs people out elsewhere and
 * clocks them in and out; a cab login must touch none of that and opens nothing in the CRM.
 *
 *  - The office makes a one-time link (it can't be guessed). The person opens it and chooses a 6-digit PIN.
 *  - After that: phone number and PIN. The phone stays signed in.
 *  - Who may sign in is checked on every request (owner()), so someone who leaves is out the same day.
 *
 * A \DomainException starting with "@" is a short code that the app turns into words.
 */
class CabLogin
{
    public const LANGS     = ['en' => 'English', 'hi' => 'हिन्दी', 'pa' => 'ਪੰਜਾਬੀ'];
    private const LINK_DAYS = 3;
    private const STAY      = 90 * 86400;   // a phone that isn't used for this long is signed out
    private const LOCK_AT   = 5;            // wrong PINs in a row, then a 15 minute wait
    private const DAY_AT    = 20;           // from this many on, one try a day, and the office is told
    private const IP_TRIES  = 60;           // wrong tries from one address in 15 minutes; a whole office can share one

    /** Last ten digits: people write the same number with +91, 0 or spaces. Null if it isn't a mobile number. */
    public static function phoneKey(mixed $phone): ?string
    {
        $d = preg_replace('/\D/', '', is_string($phone) ? $phone : '');
        $d = strlen($d) > 10 ? substr($d, -10) : $d;
        return preg_match('/^[5-9]\d{9}$/', $d) ? $d : null;
    }

    // =========================================================================
    // Who a login belongs to
    // =========================================================================

    /**
     * The vendor or cab user behind a login, or null if they may not come in (any more).
     * @return object|null the row, with ->cab added for staff
     */
    public static function owner(string $kind, int $ref): ?object
    {
        if ($kind === 'vendor') {
            return DB::table('cab_vendors')->where('id', $ref)->where('active', 1)->first();
        }
        $u = DB::table('cab_users')->where('id', $ref)->where('vendor_state', 'ok')->first();
        if (!$u || !self::stillRides($u) || ($u->user_id !== null && !DB::table('users')->where('id', $u->user_id)->where('status', 'active')->whereNull('deleted_at')->exists())) {
            return null;
        }
        $u->cab = DB::table('cabs')->where('id', $u->cab_id)->where('active', 1)->first();
        return $u->cab ? $u : null;
    }

    /** Their last day isn't over until that day's drop, which can be the next morning. */
    public static function stillRides(object $u): bool
    {
        if ($u->ends_on === null || $u->ends_on >= date('Y-m-d')) {
            return true;
        }
        if ($u->ends_on < date('Y-m-d', time() - 86400) || !$u->cab_id) {
            return false;
        }
        $svc = new CabService();
        $cab = $svc->cab((int) $u->cab_id);
        $x   = $cab ? $svc->record()->days($cab, $u->ends_on, $u->ends_on)[$u->ends_on] : null;
        return $x && $x['state'] === 'run' && $x['dropAt'] > time() - CabPortal::STAYS;   // as long as the trip is on the screen
    }

    public static function of(string $kind, int $ref): ?object
    {
        return DB::table('cab_logins')->where('kind', $kind)->where('ref_id', $ref)->first();
    }

    // =========================================================================
    // The office: make and end sign-ins
    // =========================================================================

    /** A new one-time link. Any earlier PIN and signed-in phone stops. Only call inside exclusive(). */
    public static function makeLink(string $kind, int $ref, string $phone, int $by): void
    {
        if (!self::owner($kind, $ref)) {
            throw new \DomainException($kind === 'staff' ? 'This person is not on a cab yet, so there is nothing to sign in to.' : 'That vendor is not in use.');
        }
        $key = self::phoneKey($phone);
        if ($key === null) {
            throw new \DomainException('Add their 10-digit mobile number first. They sign in with it.');
        }
        $other = DB::table('cab_logins')->where('phone_key', $key)->where(fn($q) => $q->where('kind', '!=', $kind)->orWhere('ref_id', '!=', $ref))->first();
        if ($other) {
            if ($o = self::owner($other->kind, (int) $other->ref_id)) {
                throw new \DomainException("{$o->name} already signs in with that number. Each person needs their own.");
            }
            self::end($other->kind, (int) $other->ref_id);   // left over from someone who has gone
        }
        $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $now   = date('Y-m-d H:i:s');
        $row   = ['phone_key' => $key, 'pin_hash' => null, 'link_hash' => hash('sha256', $token), 'link_enc' => (new EncryptionService())->encrypt($token),
            'link_until' => date('Y-m-d H:i:s', time() + self::LINK_DAYS * 86400), 'fails' => 0, 'locked_until' => null, 'updated_at' => $now];
        $was = self::of($kind, $ref);
        if ($was) {
            DB::table('cab_logins')->where('id', $was->id)->update($row);
            DB::table('cab_sessions')->where('login_id', $was->id)->delete();
        } else {
            DB::table('cab_logins')->insert($row + ['kind' => $kind, 'ref_id' => $ref, 'created_by' => $by ?: null, 'created_at' => $now]);
        }
    }

    /** The link to send, while it can still be used. */
    public static function link(?object $login): ?string
    {
        if (!$login || $login->link_hash === null || strtotime($login->link_until) < time()) {
            return null;
        }
        try {
            $token = (new EncryptionService())->decrypt($login->link_enc);
        } catch (\Throwable $e) {
            return null;
        }
        $host  = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $site  = preg_match('/^[a-z0-9.-]+(:[0-9]+)?$/i', $host) ? ($https ? 'https://' : 'http://') . $host : rtrim((string) ($_ENV['APP_URL'] ?? ''), '/');
        return $site . '/ride/join/' . $token;
    }

    /** Sign-in gone, with its phones and alerts. */
    public static function end(string $kind, int $ref): void
    {
        $l = self::of($kind, $ref);
        if ($l) {
            DB::table('cab_sessions')->where('login_id', $l->id)->delete();
            DB::table('cab_notices')->where('login_id', $l->id)->delete();
            DB::table('cab_logins')->where('id', $l->id)->delete();
        }
    }

    // =========================================================================
    // The phone: join, sign in, stay signed in
    // =========================================================================

    private static function slow(string $ip): void
    {
        if (DB::table('cab_tries')->where('ip', $ip)->where('at', '>', date('Y-m-d H:i:s', time() - 900))->count() >= self::IP_TRIES) {
            throw new \DomainException('@wait');
        }
    }

    private static function failed(string $ip): void
    {
        DB::table('cab_tries')->insert(['ip' => $ip, 'at' => date('Y-m-d H:i:s')]);
        if (random_int(1, 50) === 1) {
            DB::table('cab_tries')->where('at', '<', date('Y-m-d H:i:s', time() - 86400))->delete();
        }
    }

    /** @return array{0: object, 1: object} the login and its owner, for a link that can still be used */
    private static function byLink(mixed $token): array
    {
        $l = is_string($token) && preg_match('/^[A-Za-z0-9_-]{32}$/', $token) ? DB::table('cab_logins')->where('link_hash', hash('sha256', $token))->first() : null;
        $o = $l && strtotime($l->link_until) >= time() ? self::owner($l->kind, (int) $l->ref_id) : null;
        if (!$o) {
            throw new \DomainException('@link_old');
        }
        return [$l, $o];
    }

    /** What the join page shows. Opening it uses nothing up: WhatsApp fetches links by itself to show a preview. */
    public static function peek(#[\SensitiveParameter] mixed $token): array
    {
        [$l, $o] = self::byLink($token);
        return ['name' => $o->name, 'phone' => substr($l->phone_key, -4)];
    }

    /** @return string the new session's token */
    public static function join(#[\SensitiveParameter] mixed $token, #[\SensitiveParameter] mixed $pin, mixed $lang): string
    {
        if (!is_string($pin) || !preg_match('/^\d{6}$/D', $pin)) {
            throw new \DomainException('@pin_6');
        }
        [$l] = self::byLink($token);
        if (self::easy($pin, $l->phone_key)) {
            throw new \DomainException('@pin_easy');
        }
        // Only one of two phones opening the same link at once gets in
        $n = DB::table('cab_logins')->where('id', $l->id)->where('link_hash', $l->link_hash)->update(['link_hash' => null, 'link_enc' => null, 'link_until' => null,
            'pin_hash' => password_hash($pin, PASSWORD_DEFAULT), 'lang' => is_string($lang) && isset(self::LANGS[$lang]) ? $lang : $l->lang, 'fails' => 0, 'locked_until' => null, 'updated_at' => date('Y-m-d H:i:s')]);
        if ($n !== 1) {
            throw new \DomainException('@link_old');
        }
        DB::table('cab_sessions')->where('login_id', $l->id)->delete();
        if ($l->kind === 'vendor') {
            DB::table('cab_vendors')->where('id', $l->ref_id)->whereNull('opened_at')->update(['opened_at' => date('Y-m-d H:i:s')]);
        }
        return self::open((int) $l->id);
    }

    /** What someone else would try first: rows, repeats, mirrors, and parts of their own number. */
    private static function easy(#[\SensitiveParameter] string $pin, string $phone): bool
    {
        return str_contains('0123456789012345', $pin) || str_contains('9876543210987654', $pin) || preg_match('/^(\d{1,3})\1+$/', $pin) || preg_match('/^(\d)\1(\d)\2(\d)\3$/', $pin)
            || strrev($pin) === $pin || str_contains($phone, $pin);
    }

    /** @return string the new session's token */
    public static function signIn(mixed $phone, #[\SensitiveParameter] mixed $pin, string $ip): string
    {
        $key = self::phoneKey($phone);
        $l   = $key !== null ? DB::table('cab_logins')->where('phone_key', $key)->first() : null;
        self::verify($l, $pin, $ip);
        return self::open((int) $l->id);
    }

    /** The PIN is asked again before bank details. It counts towards the same lock as signing in. */
    public static function checkPin(object $login, #[\SensitiveParameter] mixed $pin, string $ip): void
    {
        self::verify(DB::table('cab_logins')->where('id', $login->id)->first(), $pin, $ip);
    }

    private static function verify(?object $l, #[\SensitiveParameter] mixed $pin, string $ip): void
    {
        self::slow($ip);
        $try = false;
        if ($l && $l->pin_hash !== null) {
            // The try is counted before the PIN is looked at, in one step, so many tries sent together can't slip
            // past the limit. A locked login answers "wrong" like any other: who has one is nobody's business.
            $now = date('Y-m-d H:i:s');
            $try = DB::table('cab_logins')->where('id', $l->id)->where(fn($q) => $q->whereNull('locked_until')->orWhere('locked_until', '<=', $now))->update([
                'locked_until' => DB::raw('CASE WHEN fails + 1 >= ' . self::DAY_AT . " THEN '" . date('Y-m-d H:i:s', time() + 86400) . "' WHEN (fails + 1) % " . self::LOCK_AT . " = 0 THEN '" . date('Y-m-d H:i:s', time() + 900) . "' ELSE NULL END"),
                'fails' => DB::raw('fails + 1')]) === 1;
        }
        // The same work whether or not the number exists
        $right = password_verify(is_string($pin) ? $pin : '', $l->pin_hash ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
        if ($try && $right && ($o = self::owner($l->kind, (int) $l->ref_id))) {
            DB::table('cab_logins')->where('id', $l->id)->update(['fails' => 0, 'locked_until' => null]);
            return;
        }
        self::failed($ip);
        if ($try && (int) DB::table('cab_logins')->where('id', $l->id)->value('fails') === self::DAY_AT && ($o = self::owner($l->kind, (int) $l->ref_id))) {
            CabVendors::bell('Wrong PIN many times', "Someone entered a wrong PIN " . self::DAY_AT . " times for {$o->name} in the cab app. If it was them, make a new link. They can try again tomorrow.", $l->kind === 'vendor' ? '/cabs/vendor?v=' . (int) $l->ref_id : '/cabs/users');
        }
        throw new \DomainException('@wrong');
    }

    private static function open(int $loginId): string
    {
        $token = bin2hex(random_bytes(32));
        $now   = date('Y-m-d H:i:s');
        DB::table('cab_sessions')->insert(['login_id' => $loginId, 'token_hash' => hash('sha256', $token), 'created_at' => $now, 'seen_at' => $now]);
        // A handful of phones per person is plenty
        $old = DB::table('cab_sessions')->where('login_id', $loginId)->orderByDesc('id')->skip(5)->take(50)->pluck('id')->all();
        if ($old) {
            DB::table('cab_sessions')->whereIn('id', $old)->delete();
        }
        return $token;
    }

    /** The signed-in person: the login row with ->owner and ->session_id. Null when signed out or no longer allowed. */
    public static function who(mixed $token): ?object
    {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return null;
        }
        $s = DB::table('cab_sessions')->where('token_hash', hash('sha256', $token))->first();
        $l = $s && strtotime($s->seen_at) > time() - self::STAY ? DB::table('cab_logins')->where('id', $s->login_id)->first() : null;
        $o = $l ? self::owner($l->kind, (int) $l->ref_id) : null;
        if (!$o) {
            return null;
        }
        if (strtotime($s->seen_at) < time() - 300) {
            $now = date('Y-m-d H:i:s');
            DB::table('cab_sessions')->where('id', $s->id)->update(['seen_at' => $now]);
            DB::table('cab_logins')->where('id', $l->id)->update(['last_seen_at' => $now]);
        } elseif ($l->last_seen_at === null) {
            DB::table('cab_logins')->where('id', $l->id)->update(['last_seen_at' => date('Y-m-d H:i:s')]);
        }
        $l->owner = $o;
        $l->session_id = (int) $s->id;
        $l->push = $s->push !== null;
        return $l;
    }

    public static function signOut(object $login): void
    {
        DB::table('cab_sessions')->where('id', $login->session_id)->delete();
    }

    public static function setLang(object $login, mixed $lang): void
    {
        if (is_string($lang) && isset(self::LANGS[$lang])) {
            DB::table('cab_logins')->where('id', $login->id)->update(['lang' => $lang]);
            $login->lang = $lang;
        }
    }

    public static function setPush(object $login, mixed $sub): bool
    {
        $at = is_array($sub) ? ($sub['endpoint'] ?? '') : '';
        if (!is_string($at) || !CabPush::allowed($at)) {
            return false;
        }
        DB::table('cab_sessions')->where('push', $at)->where('id', '!=', $login->session_id)->update(['push' => null]);   // one phone, one person
        DB::table('cab_sessions')->where('id', $login->session_id)->update(['push' => $at]);
        return $login->push = true;
    }

    // =========================================================================
    // Alerts
    // =========================================================================

    /**
     * Put a notice in someone's app and wake their phones.
     * @param array $refs vendor or cab user ids
     * @return array the ids whose phone took the alert. The notice waits in the app for the others, but they have to be called
     */
    public static function tell(string $kind, array $refs, string $what, array $data): array
    {
        $logins = $refs ? DB::table('cab_logins')->where('kind', $kind)->whereIn('ref_id', $refs)->whereNotNull('last_seen_at')->pluck('ref_id', 'id')->all() : [];
        $now    = date('Y-m-d H:i:s');
        foreach (array_keys($logins) as $id) {
            DB::table('cab_notices')->insert(['login_id' => $id, 'kind' => $what, 'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'created_at' => $now]);
        }
        $rows = $logins ? DB::table('cab_sessions')->whereIn('login_id', array_keys($logins))->whereNotNull('push')->get(['id', 'login_id', 'push'])->keyBy('id')->all() : [];
        $got  = [];
        foreach (CabPush::sendAll(array_map(fn($r) => $r->push, $rows)) as $session => $code) {
            if ($code >= 200 && $code < 300) {
                $got[] = (int) $logins[$rows[$session]->login_id];
            } elseif ($code === 404 || $code === 410) {
                DB::table('cab_sessions')->where('id', $session)->update(['push' => null]);   // the app was removed from that phone
            }
        }
        return array_values(array_unique($got));
    }

    /** Newest first, in the person's language. */
    public static function notices(object $login, int $limit = 20, bool $unseen = false): array
    {
        $rows = DB::table('cab_notices')->where('login_id', $login->id)->where('created_at', '>', date('Y-m-d H:i:s', time() - 14 * 86400))
            ->when($unseen, fn($q) => $q->whereNull('seen_at'))->orderByDesc('id')->limit($limit)->get();
        $out = [];
        foreach ($rows as $n) {
            [$title, $body] = self::words($n->kind, json_decode($n->data, true) ?: [], $login->lang);
            $out[] = ['id' => (int) $n->id, 'kind' => $n->kind, 'title' => $title, 'body' => $body, 'at' => strtotime($n->created_at) * 1000, 'new' => $n->seen_at === null];
        }
        return $out;
    }

    public static function seen(object $login, int $upTo): void
    {
        DB::table('cab_notices')->where('login_id', $login->id)->where('id', '<=', $upTo)->whereNull('seen_at')->update(['seen_at' => date('Y-m-d H:i:s')]);
    }

    /** "Thu 17 Dec, 9:00 am" */
    private static function when(int $t, string $lang): string
    {
        return $lang === 'en' ? date('D j M, g:i a', $t) : date('j/n, g:i A', $t);
    }

    /** @return array{0: string, 1: string} title and body */
    private static function words(string $kind, array $d, string $lang): array
    {
        $i    = ['en' => 0, 'hi' => 1, 'pa' => 2][$lang] ?? 0;
        $way  = (['pick' => ['Pick-up', 'पिक', 'ਪਿਕ'], 'drop' => ['Drop', 'ड्रॉप', 'ਡਰਾਪ'], 'both' => ['Pick-up and drop', 'पिक और ड्रॉप', 'ਪਿਕ ਅਤੇ ਡਰਾਪ']][$d['leg'] ?? ''] ?? ['', '', ''])[$i];
        $when = !isset($d['at']) ? '' : $way . ', ' . (($d['leg'] ?? '') === 'both' ? date($lang === 'en' ? 'D j M' : 'j/n', (int) $d['at']) : self::when((int) $d['at'], $lang));
        $rs   = fn(string $k): string => CabService::inr($d[$k] ?? 0);
        $name = (string) ($d['name'] ?? '');
        $day  = isset($d['from']) ? ($lang === 'en' ? CabService::nice($d['from'], 'j F') : date('j/n', strtotime($d['from']))) : '';
        $text = (string) ($d['text'] ?? '');
        $all  = [
            'off'    => [["{$name} is not coming", "{$name} नहीं आएंगे", "{$name} ਨਹੀਂ ਆਉਣਗੇ"], [$when, $when, $when]],
            'on'     => [["{$name} is coming after all", "{$name} अब आएंगे", "{$name} ਹੁਣ ਆਉਣਗੇ"], [$when, $when, $when]],
            'ask'    => [["New person: {$name}", "नया व्यक्ति: {$name}", "ਨਵਾਂ ਵਿਅਕਤੀ: {$name}"], ["From {$day}. Is there a seat?", "{$day} से। क्या सीट है?", "{$day} ਤੋਂ। ਕੀ ਸੀਟ ਹੈ?"]],
            'rate_y' => [["New charge approved: {$rs('rate')} a day", "नया चार्ज मंज़ूर: {$rs('rate')} रोज़", "ਨਵਾਂ ਚਾਰਜ ਮਨਜ਼ੂਰ: {$rs('rate')} ਰੋਜ਼"], ["From {$day}. {$name} is on the cab.", "{$day} से। {$name} अब कैब में हैं।", "{$day} ਤੋਂ। {$name} ਹੁਣ ਕੈਬ ਵਿੱਚ ਹਨ।"]],
            'rate_n' => [["The charge stays {$rs('rate')} a day", "चार्ज {$rs('rate')} रोज़ ही रहेगा", "ਚਾਰਜ {$rs('rate')} ਰੋਜ਼ ਹੀ ਰਹੇਗਾ"], ["Can you take {$name} at this charge?", "क्या इसी चार्ज पर {$name} को ले जा सकते हैं?", "ਕੀ ਇਸੇ ਚਾਰਜ 'ਤੇ {$name} ਨੂੰ ਲਿਜਾ ਸਕਦੇ ਹੋ?"]],
            'bank_y' => [['Bank account approved', 'बैंक खाता मंज़ूर', 'ਬੈਂਕ ਖਾਤਾ ਮਨਜ਼ੂਰ'], ['You will be paid into it.', 'पैसे इसी में आएंगे।', 'ਪੈਸੇ ਇਸੇ ਵਿੱਚ ਆਉਣਗੇ।']],
            'bank_n' => [['Bank account not approved', 'बैंक खाता मंज़ूर नहीं हुआ', 'ਬੈਂਕ ਖਾਤਾ ਮਨਜ਼ੂਰ ਨਹੀਂ ਹੋਇਆ'], ['Please call the office.', 'कृपया ऑफ़िस को फ़ोन करें।', 'ਕਿਰਪਾ ਕਰਕੇ ਦਫ਼ਤਰ ਨੂੰ ਫ਼ੋਨ ਕਰੋ।']],
            'roster' => [['New roster from the office', 'ऑफ़िस से नया रोस्टर', 'ਦਫ਼ਤਰ ਤੋਂ ਨਵਾਂ ਰੋਸਟਰ'], ['Open it on the Today page.', 'आज वाले पेज पर खोलें।', 'ਅੱਜ ਵਾਲੇ ਪੇਜ \'ਤੇ ਖੋਲ੍ਹੋ।']],
            'paid'   => [["Paid: {$rs('rate')}", "भुगतान हुआ: {$rs('rate')}", "ਭੁਗਤਾਨ ਹੋਇਆ: {$rs('rate')}"], [$text, $text, $text]],
            'late'   => [["The cab is " . (int) ($d['mins'] ?? 0) . ' minutes late', 'कैब ' . (int) ($d['mins'] ?? 0) . ' मिनट लेट है', 'ਕੈਬ ' . (int) ($d['mins'] ?? 0) . ' ਮਿੰਟ ਲੇਟ ਹੈ'], array_fill(0, 3, trim($when . '. ' . $text, '. '))],
            'other'  => [['Another cab is coming', 'दूसरी कैब आ रही है', 'ਦੂਜੀ ਕੈਬ ਆ ਰਹੀ ਹੈ'], array_fill(0, 3, implode('. ', array_filter([trim(($d['plate'] ?? '') . ', ' . ($d['driver'] ?? ''), ', '), $when, $text])))],
            'none'   => [['No cab. Please travel on your own', 'कैब नहीं आएगी। कृपया खुद आएं-जाएं', 'ਕੈਬ ਨਹੀਂ ਆਵੇਗੀ। ਕਿਰਪਾ ਕਰਕੇ ਆਪ ਆਓ-ਜਾਓ'], array_fill(0, 3, implode('. ', array_filter([$when, $text])))],
            'msg'    => [['Message from the cab vendor', 'कैब वाले का संदेश', 'ਕੈਬ ਵਾਲੇ ਦਾ ਸੁਨੇਹਾ'], [$text, $text, $text]],
        ][$kind] ?? null;
        return $all ? [$all[0][$i], $all[1][$i]] : ['', ''];
    }
}
