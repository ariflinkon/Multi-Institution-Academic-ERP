<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\Charge;
use App\Models\Member;
use App\Models\Order;
use App\Models\Receipt;
use App\Services\Acts\Cash;
use App\Support\Reach;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Paying online with the institute's own merchant account. The money goes to the institute and never passes GeckoX. Without keys the choice is not shown. */
class Gateway
{
    /** @return array{name: string, keys: array<string, string>} */
    private static function account(): array
    {
        $s = Tenant::institute()->secrets;

        return filled($s['gateway'] ?? null) ? ['name' => $s['gateway'], 'keys' => $s['keys'] ?? []] : throw new Refused('NOT_FOUND', 'অনলাইন পেমেন্ট চালু নেই।', 'Online payment is not on.', 404);
    }

    /** @param list<string> $charges @return string where the guardian pays */
    public static function start(Member $me, array $charges): string
    {
        $a = self::account();
        $all = Charge::with('student')->whereIn('uuid', $charges)->get();
        $all->each(fn (Charge $c) => Reach::student($c->student));
        $dues = Book::dues($all->modelKeys());
        $lines = $all->filter(fn (Charge $c): bool => $dues[$c->id] > 0)->map(fn (Charge $c): array => ['charge' => $c->uuid, 'amount' => $dues[$c->id]])->values()->all();
        $total = array_sum(array_column($lines, 'amount'));
        $total > 0 || throw new Refused('PAID', 'এই বিলগুলো পরিশোধ হয়ে গেছে।', 'These bills are paid.');
        $o = Order::create(['uuid' => (string) Str::uuid(), 'gateway' => $a['name'], 'member_id' => $me->id, 'amount' => $total, 'charges' => $lines]);

        return $a['name'] === 'bkash' ? self::bkash($o, $a['keys']) : self::ssl($o, $a['keys'], $me);
    }

    private static function live(array $k): bool
    {
        return ($k['test'] ?? '') !== '1';
    }

    private static function ssl(Order $o, array $k, Member $me): string
    {
        $back = url("api/public/paid/$o->uuid");
        $answer = Http::asForm()->timeout(15)->post('https://'.(self::live($k) ? 'securepay' : 'sandbox').'.sslcommerz.com/gwprocess/v4/api.php', ['store_id' => $k['store_id'] ?? '', 'store_passwd' => $k['store_password'] ?? '', 'total_amount' => number_format($o->amount / 100, 2, '.', ''), 'currency' => 'BDT', 'tran_id' => $o->uuid, 'success_url' => $back, 'fail_url' => $back, 'cancel_url' => $back, 'ipn_url' => $back,
            // The company asks for these; it gets the institute's own address and no name of a child.
            'cus_name' => $me->name, 'cus_email' => 'pay@'.parse_url((string) config('app.url'), PHP_URL_HOST), 'cus_add1' => 'Bangladesh', 'cus_city' => 'Bangladesh', 'cus_country' => 'Bangladesh', 'cus_phone' => $me->phone ?? '', 'shipping_method' => 'NO', 'product_name' => 'Fees', 'product_category' => 'Education', 'product_profile' => 'non-physical-goods'])->json();

        return $answer['GatewayPageURL'] ?? throw new Refused('GATEWAY', 'অনলাইন পেমেন্ট এখন চালু করা যাচ্ছে না। পরে চেষ্টা করুন বা অফিসে দিন।', 'Online payment does not answer: '.($answer['failedreason'] ?? ''));
    }

    private static function bkashBase(array $k): string
    {
        return 'https://tokenized.'.(self::live($k) ? 'pay' : 'sandbox').'.bka.sh/v1.2.0-beta/tokenized/checkout';
    }

    /** @return array<string, string> */
    private static function bkashHead(array $k): array
    {
        $t = Http::timeout(15)->withHeaders(['username' => $k['username'] ?? '', 'password' => $k['password'] ?? ''])->post(self::bkashBase($k).'/token/grant', ['app_key' => $k['app_key'] ?? '', 'app_secret' => $k['app_secret'] ?? ''])->json();

        return ['Authorization' => $t['id_token'] ?? throw new Refused('GATEWAY', 'বিকাশ এখন সাড়া দিচ্ছে না।', 'bKash does not answer.'), 'X-App-Key' => $k['app_key'] ?? ''];
    }

    private static function bkash(Order $o, array $k): string
    {
        $answer = Http::timeout(15)->withHeaders(self::bkashHead($k))->post(self::bkashBase($k).'/create', ['mode' => '0011', 'payerReference' => 'fees', 'callbackURL' => url("api/public/paid/$o->uuid"), 'amount' => number_format($o->amount / 100, 2, '.', ''), 'currency' => 'BDT', 'intent' => 'sale', 'merchantInvoiceNumber' => substr(str_replace('-', '', $o->uuid), 0, 20)])->json();
        $o->update(['trx' => $answer['paymentID'] ?? null]);

        return $answer['bkashURL'] ?? throw new Refused('GATEWAY', 'বিকাশ এখন সাড়া দিচ্ছে না।', 'bKash does not answer.');
    }

    /** The browser comes back, or the company calls. Neither is believed: the company is asked whether the money is there. */
    public static function back(Order $o, array $q): bool
    {
        if ($o->state === 'paid') {
            return true;
        }
        $k = self::account()['keys'];
        if ($o->gateway === 'bkash') {
            $answer = ($q['status'] ?? '') === 'success' ? Http::timeout(20)->withHeaders(self::bkashHead($k))->post(self::bkashBase($k).'/execute', ['paymentID' => $o->trx])->json() : null;
            // Asked a second time, bKash refuses to carry it out again but still says how it ended.
            if (($answer['transactionStatus'] ?? '') !== 'Completed' && $o->trx) {
                $answer = Http::timeout(20)->withHeaders(self::bkashHead($k))->post(self::bkashBase($k).'/payment/status', ['paymentID' => $o->trx])->json();
            }
            [$good, $trx, $amount] = [($answer['transactionStatus'] ?? '') === 'Completed', $answer['trxID'] ?? null, (float) ($answer['amount'] ?? 0)];
        } else {
            $answer = filled($q['val_id'] ?? null) ? Http::timeout(20)->get('https://'.(self::live($k) ? 'securepay' : 'sandbox').'.sslcommerz.com/validator/api/validationserverAPI.php', ['val_id' => $q['val_id'], 'store_id' => $k['store_id'] ?? '', 'store_passwd' => $k['store_password'] ?? '', 'format' => 'json'])->json() : null;
            [$good, $trx, $amount] = [in_array($answer['status'] ?? '', ['VALID', 'VALIDATED'], true) && ($answer['tran_id'] ?? '') === $o->uuid, $answer['bank_tran_id'] ?? null, (float) ($answer['amount'] ?? 0)];
        }
        if (! $good || (int) round($amount * 100) < $o->amount) {
            return false;
        }
        // The browser and the call can come at the same moment: the first one writes, the second finds it done.
        Tenant::change(function () use ($o, $trx): void {
            $o->refresh();
            if ($o->state !== 'paid' && ! Receipt::byUuid($o->uuid)) {
                app(Cash::class)->take(['uuid' => $o->uuid, 'account' => $o->gateway === 'bkash' ? 'bkash' : 'card', 'trx' => $trx, 'lines' => $o->charges, 'note' => 'অনলাইন'], CarbonImmutable::now());
            }
            $o->update(['state' => 'paid', 'data' => ['trx' => $trx]]);
        });

        return true;
    }
}
