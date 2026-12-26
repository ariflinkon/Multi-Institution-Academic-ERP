<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\Conflict;
use App\Models\Op;
use App\Services\Acts\Cash;
use App\Services\Acts\Daily;
use App\Services\Acts\Exams;
use App\Services\Acts\Home;
use App\Services\Acts\Office;
use App\Services\Acts\People;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Everything that changes an institute comes through here as an act with a uuid made on the device. An act is done once, however often it is sent, and
 * wholly or not at all. One that was written without internet and cannot be done any more is not dropped: it waits in the list of conflicts.
 */
class Desk
{
    /** Whether the act that is done now was written without internet. */
    public static bool $offline = false;

    /** The letters of the device that sends, for the numbers of receipts. */
    public static ?string $prefix = null;

    /** act => [class, method, right]. '*' is all staff, 'home' is guardians and students, '' only the owner; several rights: one of them is enough. */
    public const ACTS = [
        'student.save' => [People::class, 'student', 'students'], 'student.import' => [People::class, 'import', 'students'], 'student.consent' => [People::class, 'consent', 'students'],
        'group.save' => [People::class, 'group', 'settings'], 'group.close' => [People::class, 'close', 'settings'], 'subject.save' => [People::class, 'subject', 'settings'],
        'enrol.join' => [People::class, 'join', 'students'], 'enrol.leave' => [People::class, 'leave', 'students'], 'enrol.admit' => [People::class, 'admit', 'students'], 'enrol.pause' => [People::class, 'pause', 'students'], 'enrol.move' => [People::class, 'move', 'students'], 'enrol.promote' => [People::class, 'promote', 'students'],
        'fee.discount' => [People::class, 'discount', 'fees,students'], 'fee.discount.end' => [People::class, 'discountEnd', 'fees,students'], 'fee.terms' => [People::class, 'terms', 'fees,students'],
        'member.save' => [People::class, 'member', 'staff'], 'pins.make' => [People::class, 'pins', 'students,staff'], 'branch.save' => [People::class, 'branch', ''], 'member.prefs' => [People::class, 'prefs', 'any'],

        'sheet.mark' => [Daily::class, 'mark', 'attend,transport'], 'sheet.scan' => [Daily::class, 'scan', 'attend,gate'], 'staff.day' => [Daily::class, 'staffDay', 'staff'], 'lesson.save' => [Daily::class, 'lesson', 'teach'],
        'recite.save' => [Daily::class, 'recite', 'hifz'], 'meal.mark' => [Daily::class, 'meals', 'hostel'],

        'fee.run' => [Cash::class, 'run', 'fees'], 'fee.charge' => [Cash::class, 'charge', 'fees'], 'fee.waive' => [Cash::class, 'waive', 'fees'],
        'receipt.take' => [Cash::class, 'take', 'fees'], 'receipt.cancel' => [Cash::class, 'cancel', 'fees,donate'], 'receipt.refund' => [Cash::class, 'refund', 'fees'],
        'entry.voucher' => [Cash::class, 'voucher', 'money,hostel'], 'entry.undo' => [Cash::class, 'undo', 'money'], 'money.move' => [Cash::class, 'move', 'money'], 'money.opening' => [Cash::class, 'opening', 'approve'], 'fund.move' => [Cash::class, 'fund', 'money'],
        'donation.take' => [Cash::class, 'donate', 'donate'], 'sale.make' => [Cash::class, 'sell', 'fees,store'], 'stock.write' => [Cash::class, 'stock', 'store,hostel'], 'pocket.write' => [Cash::class, 'pocket', 'fees,hostel'],
        'wage.run' => [Cash::class, 'wages', 'money'], 'wage.pay' => [Cash::class, 'wage', 'money'], 'staff.pay' => [Cash::class, 'staffPay', 'money'], 'share.run' => [Cash::class, 'shares', 'money'], 'conflict.fix' => [Cash::class, 'conflict', 'fees,approve'],

        'exam.save' => [Exams::class, 'save', 'exams'], 'paper.save' => [Exams::class, 'paper', 'exams'], 'paper.marks' => [Exams::class, 'marks', 'teach,exams'], 'exam.calc' => [Exams::class, 'calc', 'exams'], 'result.remark' => [Exams::class, 'remark', 'teach,exams'],
        'exam.publish' => [Exams::class, 'publish', 'exams'], 'exam.fix' => [Exams::class, 'fix', 'exams,teach'], 'exam.seats' => [Exams::class, 'seats', 'exams'], 'paper.mcq' => [Exams::class, 'mcq', 'exams,teach'], 'omr.save' => [Exams::class, 'sheet', 'exams,teach'],
        'attempt.start' => [Exams::class, 'start', 'home'], 'attempt.answer' => [Exams::class, 'finish', 'home'],

        'record.save' => [Office::class, 'record', '*'], 'record.gone' => [Office::class, 'gone', '*'], 'notice.send' => [Office::class, 'notice', 'notice'], 'pickup.out' => [Office::class, 'handover', 'gate'], 'medicine.give' => [Office::class, 'give', 'teach,gate'],
        'institute.save' => [Office::class, 'institute', 'settings'], 'approval.vote' => [Approvals::class, 'vote', 'approve'], 'closure.make' => [Office::class, 'closure', 'settings'], 'document.make' => [Office::class, 'document', 'students'], 'document.cancel' => [Office::class, 'documentCancel', 'approve'],
        'talk.write' => [Office::class, 'talk', 'any'], 'talk.gone' => [Office::class, 'talkGone', 'approve'], 'complaint.step' => [Office::class, 'complaintStep', '*'], 'message.shared' => [Office::class, 'shared', '*'], 'staffleave.ask' => [Office::class, 'staffLeave', '*'],

        'home.record' => [Home::class, 'record', 'home'], 'home.seen' => [Home::class, 'seen', 'home'], 'home.pin' => [Home::class, 'pickupPin', 'home'], 'home.consent' => [Home::class, 'consent', 'home'], 'complaint.make' => [Office::class, 'complaint', 'any'],
    ];

    /** Answers with first PINs are given once and not kept. */
    private const ONCE = ['pins.make', 'home.pin'];

    /** @param array{uuid: string, type: string, data: array<string, mixed>, at?: ?string, offline?: ?bool} $act @return array<string, mixed> */
    public function run(array $act): array
    {
        $done = fn (): ?array => ($op = Op::where('uuid', $act['uuid'])->first()) ? ['uuid' => $act['uuid'], 'ok' => true, 'result' => $op->result] : null;
        if ($before = $done()) {
            return $before;
        }
        $at = CarbonImmutable::parse($act['at'] ?? 'now')->setTimezone(config('app.timezone'));
        // The clock of a phone can be wrong. Nothing happens in the future, and nothing older than what a phone may have kept.
        $at = $at->isFuture() || $at->lt(now()->subDays(60)) ? CarbonImmutable::now() : $at;
        self::$offline = (bool) ($act['offline'] ?? false);
        try {
            return Tenant::change(function () use ($act, $at, $done): array {
                if ($before = $done()) {
                    return $before;
                }
                $result = $this->do($act['type'], $act['data'], $at);
                Op::create(['uuid' => $act['uuid'], 'type' => $act['type'], 'result' => in_array($act['type'], self::ONCE, true) ? null : $result, 'member_id' => Tenant::member()?->id]);

                return ['uuid' => $act['uuid'], 'ok' => true, 'result' => $result];
            });
        } catch (Throwable $e) {
            $no = self::refusal($e) ?? throw $e;
            unset($act['data']['pin']);
            if (! ($act['offline'] ?? false)) {
                return ['uuid' => $act['uuid'], 'ok' => false, 'error' => ['code' => $no->reason, 'bn' => $no->bn, 'en' => $no->en] + $no->details];
            }

            return Tenant::change(function () use ($act, $at, $no): array {
                $c = Conflict::create(['branch_id' => Tenant::branch()->id, 'member_id' => Tenant::member()?->id, 'type' => $act['type'], 'data' => $act['data'], 'reason' => $no->reason, 'bn' => $no->bn, 'en' => $no->en, 'at' => $at]);
                $result = ['conflict' => $c->uuid];
                Op::create(['uuid' => $act['uuid'], 'type' => $act['type'], 'result' => $result, 'member_id' => Tenant::member()?->id]);

                return ['uuid' => $act['uuid'], 'ok' => true, 'result' => $result];
            });
        }
    }

    /** One act, inside a change that is open. One that others said yes to is not asked again who may do it. @param array<string, mixed> $data @return array<string, mixed>|null */
    public function do(string $type, array $data, CarbonImmutable $at, bool $approved = false): ?array
    {
        [$class, $method, $right] = self::ACTS[$type] ?? throw new Refused('UNKNOWN', 'অ্যাপটি আপডেট করুন।', 'Please update the app.');
        $me = Tenant::member();
        $may = $approved || $me === null || match ($right) {
            'any' => true, '*' => $me->isStaff(), 'home' => ! $me->isStaff(), '' => $me->role === 'owner',
            default => collect(explode(',', $right))->contains(fn (string $r): bool => $me->can($r)),
        };
        $may || throw new Refused('NOT_ALLOWED', 'এই কাজের অনুমতি আপনার নেই।', 'You are not allowed to do that.', 403);

        return app($class)->$method($data, $at);
    }

    public static function refusal(Throwable $e): ?Refused
    {
        return match (true) {
            $e instanceof Refused => $e,
            $e instanceof ValidationException => new Refused('INVALID', 'কিছু ঘর ঠিকভাবে পূরণ হয়নি: '.implode(', ', array_keys($e->errors())), implode(' ', array_merge(...array_values($e->errors()))), 422, ['fields' => $e->errors()]),
            $e instanceof ModelNotFoundException => new Refused('NOT_FOUND', 'যা খুঁজছেন তা পাওয়া যায়নি।', 'It was not found.', 404),
            default => null,
        };
    }
}
