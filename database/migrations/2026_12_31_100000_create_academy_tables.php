<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** All tables of the product. A row of an institute goes with its institute. Money is whole paisa. */
return new class extends Migration
{
    /** A table that devices keep a copy of: a uuid made on the device and the number of the last change. */
    private function synced(string $name, Closure $more): void
    {
        Schema::create($name, function (Blueprint $t) use ($more): void {
            $t->id();
            $t->foreignId('institute_id')->constrained()->cascadeOnDelete();
            $t->uuid('uuid');
            $t->unsignedBigInteger('rev')->default(0);
            $more($t);
            $t->timestamps();
            $t->unique(['institute_id', 'uuid']);
            $t->index(['institute_id', 'rev']);
        });
    }

    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $t): void {
            $t->string('name', 40)->primary();
            $t->longText('value')->nullable();
            $t->timestamps();
        });
        Schema::create('institutes', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->unsignedBigInteger('hub_user_id')->nullable()->index();
            $t->string('license', 40)->nullable();
            $t->string('code', 8)->unique();
            $t->string('slug', 60)->unique();
            $t->string('domain', 120)->nullable()->unique();
            $t->string('name', 160);
            $t->string('name_en', 160)->nullable();
            $t->string('name_ar', 160)->nullable();
            $t->json('kinds');
            $t->string('phone', 20)->nullable();
            $t->string('address', 300)->nullable();
            $t->string('logo', 160)->nullable();
            $t->json('settings');
            $t->longText('secrets')->nullable();
            $t->json('access')->nullable();
            $t->timestamp('access_checked_at')->nullable();
            $t->timestamp('active_at')->nullable();
            $t->timestamp('backup_at')->nullable();
            $t->string('suspended_reason', 300)->nullable();
            $t->timestamp('delete_requested_at')->nullable();
            $t->unsignedBigInteger('rev')->default(0);
            $t->timestamps();
        });
        $this->synced('branches', function (Blueprint $t): void {
            $t->string('name', 120);
            $t->string('phone', 20)->nullable();
            $t->string('address', 300)->nullable();
            $t->boolean('is_active')->default(true);
        });
        $this->synced('families', function (Blueprint $t): void {
            $t->string('name', 120);
            $t->string('phone', 20)->nullable();
            $t->string('address', 300)->nullable();
            $t->json('data')->nullable();
            $t->index(['institute_id', 'phone']);
        });
        $this->synced('students', function (Blueprint $t): void {
            $t->foreignId('branch_id');
            $t->foreignId('family_id');
            $t->string('code', 24);
            $t->string('name', 120);
            $t->string('name_en', 120)->nullable();
            $t->string('gender', 1)->nullable();
            $t->date('born_on')->nullable();
            $t->string('state', 12)->default('active');
            $t->uuid('photo')->nullable();
            $t->json('data')->nullable();
            $t->json('consents')->nullable();
            $t->text('sealed')->nullable();
            $t->unique(['institute_id', 'code']);
            $t->index(['institute_id', 'family_id']);
        });
        $this->synced('members', function (Blueprint $t): void {
            $t->foreignId('branch_id');
            $t->unsignedBigInteger('hub_user_id')->nullable();
            $t->foreignId('family_id')->nullable();
            $t->foreignId('student_id')->nullable();
            $t->string('role', 16);
            $t->string('name', 120);
            $t->string('phone', 20)->nullable();
            $t->string('staff_no', 20)->nullable();
            $t->string('pin')->nullable();
            $t->boolean('pin_first')->default(true);
            $t->unsignedTinyInteger('pin_misses')->default(0);
            $t->timestamp('pin_locked_until')->nullable();
            $t->boolean('is_active')->default(true);
            $t->json('rights')->nullable();
            $t->json('prefs')->nullable();
            $t->json('data')->nullable();
            $t->text('sealed')->nullable();
            $t->index(['institute_id', 'phone']);
        });
        $this->synced('groups', function (Blueprint $t): void {
            $t->foreignId('branch_id');
            $t->string('kind', 10);                                   // class, jamat, hifz, batch, extra
            $t->string('name', 120);
            $t->string('section', 40)->nullable();
            $t->string('shift', 40)->nullable();
            $t->string('stream', 60)->nullable();
            $t->uuid('session')->nullable();
            $t->uuid('course')->nullable();
            $t->foreignId('teacher_id')->nullable();
            $t->uuid('room')->nullable();
            $t->unsignedInteger('seats')->nullable();
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->string('state', 10)->default('active');
            $t->integer('sort')->default(0);
            $t->json('fees')->nullable();
            $t->json('times')->nullable();
            $t->json('data')->nullable();
        });
        $this->synced('subjects', function (Blueprint $t): void {
            $t->foreignId('group_id');
            $t->foreignId('teacher_id')->nullable();
            $t->string('name', 120);
            $t->integer('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->json('data')->nullable();
            $t->index('group_id');
        });
        $this->synced('enrolments', function (Blueprint $t): void {
            $t->foreignId('student_id');
            $t->foreignId('group_id');
            $t->unsignedInteger('roll')->nullable();
            $t->string('state', 10)->default('active');              // active, waiting, paused, left, done
            $t->date('joined_on');
            $t->date('left_on')->nullable();
            $t->json('fee')->nullable();
            $t->json('data')->nullable();
            $t->index(['institute_id', 'student_id']);
            $t->index('group_id');
        });
        $this->synced('sheets', function (Blueprint $t): void {
            $t->foreignId('group_id');
            $t->date('day');
            $t->string('slot', 12)->default('');
            $t->json('marks');
            $t->foreignId('member_id')->nullable();
            $t->unique(['group_id', 'day', 'slot']);
            $t->index(['institute_id', 'day']);
        });
        $this->synced('staff_days', function (Blueprint $t): void {
            $t->foreignId('member_id');
            $t->date('day');
            $t->string('state', 1);
            $t->string('came', 5)->nullable();
            $t->string('went', 5)->nullable();
            $t->string('note', 200)->nullable();
            $t->unique(['member_id', 'day']);
        });
        // ------------------------------------------------------------------ money: these five only grow
        $this->synced('charges', function (Blueprint $t): void {
            $t->foreignId('student_id');
            $t->foreignId('enrolment_id')->nullable();
            $t->foreignId('group_id')->nullable();
            $t->string('head', 40);
            $t->string('period', 40);
            $t->string('label', 160);
            $t->bigInteger('amount');
            $t->bigInteger('discount')->default(0);
            $t->date('due_on');
            $t->json('data')->nullable();
            $t->foreignId('member_id')->nullable();
            // The same month of the same enrolment is charged once, whoever asks and however often.
            $t->unique(['enrolment_id', 'head', 'period']);
            $t->index(['institute_id', 'student_id']);
        });
        $this->synced('changes', function (Blueprint $t): void {
            $t->foreignId('charge_id');
            $t->bigInteger('amount');
            $t->string('kind', 12);                                   // waiver, discount, closure, left, fix
            $t->string('reason', 300);
            $t->foreignId('member_id')->nullable();
            $t->foreignId('approved_by')->nullable();
            $t->index('charge_id');
        });
        $this->synced('receipts', function (Blueprint $t): void {
            $t->foreignId('branch_id');
            $t->string('no', 24);
            $t->string('kind', 10);                                   // fee, donation, sale, pocket, other
            $t->foreignId('family_id')->nullable();
            $t->foreignId('student_id')->nullable();
            $t->uuid('donor')->nullable();
            $t->bigInteger('total');
            $t->string('account', 40);
            $t->string('trx', 80)->nullable();
            $t->date('day');
            $t->timestamp('at')->nullable();
            $t->foreignId('member_id')->nullable();
            $t->foreignId('cancels_id')->nullable()->unique();
            $t->string('token', 32)->unique();
            $t->json('data')->nullable();
            $t->unique(['institute_id', 'no']);
            $t->index(['institute_id', 'day']);
        });
        $this->synced('pays', function (Blueprint $t): void {
            $t->foreignId('receipt_id');
            $t->foreignId('charge_id')->nullable();                   // empty: paid before there was a bill
            $t->foreignId('student_id');
            $t->bigInteger('amount');
            $t->index('charge_id');
            $t->index('receipt_id');
        });
        $this->synced('entries', function (Blueprint $t): void {
            $t->foreignId('branch_id');
            $t->date('day');
            $t->string('account', 60);
            $t->string('fund', 40)->default('general');
            $t->string('head', 60);
            $t->string('kind', 12);
            $t->bigInteger('amount');
            $t->foreignId('member_id')->nullable();
            $t->uuid('party')->nullable();
            $t->foreignId('group_id')->nullable();
            $t->foreignId('receipt_id')->nullable();
            $t->foreignId('undoes_id')->nullable();
            $t->string('ref', 80)->nullable();
            $t->string('note', 300)->nullable();
            $t->json('data')->nullable();
            $t->index(['institute_id', 'day']);
            $t->index(['institute_id', 'account']);
            $t->index(['institute_id', 'fund']);
        });
        $this->synced('shares', function (Blueprint $t): void {
            $t->foreignId('member_id');
            $t->foreignId('group_id')->nullable();
            $t->string('period', 7);
            $t->string('kind', 10);                                   // percent, class, student, monthly, paid
            $t->bigInteger('amount');
            $t->bigInteger('base')->default(0);
            $t->decimal('rate', 12, 2)->default(0);
            $t->string('ref', 90);
            $t->json('data')->nullable();
            $t->unique(['institute_id', 'ref']);
            $t->index(['institute_id', 'member_id']);
        });
        $this->synced('moves', function (Blueprint $t): void {
            $t->foreignId('branch_id');
            $t->uuid('good');
            $t->date('day');
            $t->string('kind', 10);                                   // buy, sell, use, give, back, count
            $t->decimal('qty', 14, 3);
            $t->bigInteger('price')->default(0);
            $t->foreignId('student_id')->nullable();
            $t->foreignId('member_id')->nullable();
            $t->string('note', 200)->nullable();
            $t->index(['institute_id', 'good']);
        });
        // ------------------------------------------------------------------ learning
        $this->synced('lessons', function (Blueprint $t): void {
            $t->foreignId('group_id');
            $t->foreignId('subject_id')->nullable();
            $t->foreignId('member_id')->nullable();
            $t->date('day');
            $t->string('state', 10)->default('done');                 // done, cancelled, makeup
            $t->string('title', 300)->nullable();
            $t->text('homework')->nullable();
            $t->json('data')->nullable();
            $t->index(['group_id', 'day']);
        });
        $this->synced('exams', function (Blueprint $t): void {
            $t->string('name', 160);
            $t->string('kind', 10)->default('term');                  // term, test, mcq, hifz, admission
            $t->uuid('session')->nullable();
            $t->string('state', 10)->default('draft');                // draft, marking, published
            $t->timestamp('publish_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->json('data');
        });
        $this->synced('papers', function (Blueprint $t): void {
            $t->foreignId('exam_id');
            $t->foreignId('group_id')->nullable();
            $t->foreignId('subject_id')->nullable();
            $t->string('name', 160);
            $t->date('day')->nullable();
            $t->string('starts', 5)->nullable();
            $t->unsignedSmallInteger('minutes')->nullable();
            $t->json('parts');
            $t->json('marks')->nullable();
            $t->json('data')->nullable();
            $t->foreignId('member_id')->nullable();
            $t->index('exam_id');
        });
        $this->synced('results', function (Blueprint $t): void {
            $t->foreignId('exam_id');
            $t->foreignId('group_id');
            $t->foreignId('enrolment_id');
            $t->foreignId('student_id');
            $t->decimal('total', 9, 2);
            $t->decimal('full', 9, 2);
            $t->decimal('gpa', 4, 2)->nullable();
            $t->string('grade', 40)->nullable();
            $t->unsignedInteger('place')->nullable();
            $t->json('data');
            $t->string('pin', 8);
            $t->unique(['exam_id', 'enrolment_id']);
        });
        $this->synced('attempts', function (Blueprint $t): void {
            $t->foreignId('paper_id');
            $t->foreignId('student_id');
            $t->string('source', 6);                                  // online, omr
            $t->json('answers');
            $t->decimal('score', 8, 2)->nullable();
            $t->string('state', 8)->default('open');                  // open, doubt, done
            $t->timestamp('started_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->json('data')->nullable();
            $t->unique(['paper_id', 'student_id']);
        });
        $this->synced('recites', function (Blueprint $t): void {
            $t->foreignId('student_id');
            $t->foreignId('member_id')->nullable();
            $t->date('day');
            $t->string('kind', 8);                                    // sabaq, seven, old
            $t->unsignedTinyInteger('para');
            $t->json('data');
            $t->unsignedSmallInteger('mistakes')->default(0);
            $t->unsignedSmallInteger('stuck')->default(0);
            $t->unsignedSmallInteger('tajweed')->default(0);
            $t->string('quality', 6)->default('good');                // good, mid, weak
            $t->index(['student_id', 'day']);
        });
        $this->synced('meals', function (Blueprint $t): void {
            $t->foreignId('student_id');
            $t->date('day');
            $t->json('marks');
            $t->unique(['student_id', 'day']);
        });
        // ------------------------------------------------------------------ registers: their fields are in app/Support/Kinds.php
        $this->synced('records', function (Blueprint $t): void {
            $t->foreignId('branch_id')->nullable();
            $t->string('kind', 20);
            $t->uuid('ref')->nullable();
            $t->foreignId('student_id')->nullable();
            $t->foreignId('group_id')->nullable();
            $t->date('day')->nullable();
            $t->string('state', 14)->nullable();
            $t->json('data');
            $t->foreignId('member_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->index(['institute_id', 'kind', 'day']);
            $t->index(['institute_id', 'student_id']);
        });
        $this->synced('talks', function (Blueprint $t): void {
            $t->foreignId('student_id')->nullable();
            $t->foreignId('group_id')->nullable();
            $t->uuid('thread')->nullable();
            $t->foreignId('member_id');
            $t->string('side', 6);
            $t->text('body');
            $t->uuid('file')->nullable();
            $t->boolean('is_active')->default(true);
            $t->index(['institute_id', 'student_id']);
            $t->index(['institute_id', 'group_id']);
        });
        $this->synced('documents', function (Blueprint $t): void {
            $t->string('type', 16);
            $t->string('no', 30);
            $t->foreignId('student_id');
            $t->date('day');
            $t->string('token', 32)->unique();
            $t->string('cancelled', 300)->nullable();
            $t->json('data');
            $t->foreignId('member_id')->nullable();
            $t->unique(['institute_id', 'type', 'no']);
        });
        $this->synced('approvals', function (Blueprint $t): void {
            $t->string('type', 30);
            $t->string('title', 300);
            $t->string('reason', 300)->nullable();
            $t->json('data');
            $t->unsignedTinyInteger('needs')->default(1);
            $t->json('votes')->nullable();
            $t->string('state', 10)->default('waiting');
            $t->foreignId('member_id')->nullable();
        });
        $this->synced('conflicts', function (Blueprint $t): void {
            $t->foreignId('branch_id')->nullable();
            $t->foreignId('member_id')->nullable();
            $t->string('type', 40);
            $t->json('data');
            $t->string('reason', 40);
            $t->string('bn', 400);
            $t->string('en', 400);
            $t->timestamp('at')->nullable();
            $t->timestamp('fixed_at')->nullable();
            $t->string('fixed_note', 300)->nullable();
        });
        // ------------------------------------------------------------------ not on devices
        $own = function (string $name, Closure $more): void {
            Schema::create($name, function (Blueprint $t) use ($more): void {
                $t->id();
                $t->foreignId('institute_id')->constrained()->cascadeOnDelete();
                $more($t);
                $t->timestamps();
            });
        };
        $own('complaints', function (Blueprint $t): void {
            $t->uuid('uuid')->unique();
            $t->string('kind', 20);
            $t->text('body');
            $t->string('about', 160)->nullable();
            $t->foreignId('against_id')->nullable();
            $t->foreignId('by_id')->nullable();
            $t->string('contact', 160)->nullable();
            $t->string('track', 12);
            $t->json('for');
            $t->unique(['institute_id', 'track']);
        });
        $own('complaint_steps', function (Blueprint $t): void {
            $t->foreignId('complaint_id');
            $t->foreignId('member_id')->nullable();
            $t->string('state', 12)->nullable();
            $t->text('body');
        });
        $own('seens', function (Blueprint $t): void {
            $t->uuid('subject');
            $t->foreignId('member_id');
            $t->json('data')->nullable();
            $t->unique(['subject', 'member_id']);
        });
        $own('logins', function (Blueprint $t): void {
            $t->foreignId('member_id');
            $t->boolean('by_pin')->default(false);
            $t->boolean('app')->default(false);
            $t->string('prefix', 4)->nullable();
            $t->char('token', 64)->unique();
            $t->string('agent', 190)->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('seen_at')->nullable();
            $t->timestamp('synced_at')->nullable();
        });
        $own('push_ends', function (Blueprint $t): void {
            $t->foreignId('member_id');
            $t->char('hash', 64)->unique();
            $t->text('endpoint');
            $t->string('key', 120);
            $t->string('auth', 60);
        });
        $own('pushes', function (Blueprint $t): void {
            $t->foreignId('member_id')->index();
            $t->string('event', 20);
            $t->string('title', 160);
            $t->string('body', 400);
            $t->string('link', 160)->nullable();
            $t->string('ref', 100)->nullable();
            $t->foreignId('student_id')->nullable();
            $t->string('state', 8)->default('waiting');
            $t->timestamp('shared_at')->nullable();
            $t->string('shared_by', 12)->nullable();
            $t->unique(['member_id', 'ref']);
            $t->index(['state', 'id']);
        });
        $own('files', function (Blueprint $t): void {
            $t->uuid('uuid')->unique();
            $t->string('subject', 16);
            $t->uuid('subject_uuid');
            $t->foreignId('student_id')->nullable();
            $t->string('type', 40)->default('image/jpeg');
            $t->unsignedInteger('bytes');
            $t->foreignId('member_id')->nullable();
            $t->index(['institute_id', 'subject_uuid']);
        });
        $own('ops', function (Blueprint $t): void {
            $t->uuid('uuid');
            $t->string('type', 40);
            $t->json('result')->nullable();
            $t->foreignId('member_id')->nullable();
            $t->unique(['institute_id', 'uuid']);
        });
        $own('audits', function (Blueprint $t): void {
            $t->foreignId('member_id')->nullable();
            $t->string('action', 40);
            $t->string('subject', 60)->nullable();
            $t->json('details')->nullable();
            $t->index(['institute_id', 'id']);
        });
        $own('orders', function (Blueprint $t): void {               // online payments through the institute's own merchant account
            $t->uuid('uuid')->unique();
            $t->string('gateway', 12);
            $t->foreignId('member_id');
            $t->bigInteger('amount');
            $t->json('charges');
            $t->string('state', 10)->default('open');
            $t->string('trx', 80)->nullable();
            $t->json('data')->nullable();
        });
        Schema::create('counters', function (Blueprint $t): void {
            $t->foreignId('institute_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->unsignedBigInteger('value')->default(0);
            $t->primary(['institute_id', 'name']);
        });
        Schema::create('messages', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignId('institute_id')->constrained()->cascadeOnDelete();
            $t->string('channel', 10);
            $t->string('event', 30);
            $t->string('address', 120);
            $t->text('body');
            $t->unsignedSmallInteger('parts')->default(1);
            $t->unsignedInteger('cost')->default(0);
            $t->string('state', 10);
            $t->string('reason', 200)->nullable();
            $t->char('month', 7);
            $t->string('ref', 100)->nullable();
            $t->timestamps();
            $t->index(['state', 'created_at']);
            $t->index(['institute_id', 'month']);
        });
    }

    public function down(): void
    {
        foreach (['messages', 'counters', 'orders', 'audits', 'ops', 'files', 'pushes', 'push_ends', 'logins', 'seens', 'complaint_steps', 'complaints', 'conflicts', 'approvals', 'documents', 'talks', 'records', 'meals', 'recites', 'attempts', 'results', 'papers', 'exams', 'lessons', 'moves', 'shares', 'entries', 'pays', 'receipts', 'changes', 'charges', 'staff_days', 'sheets', 'enrolments', 'subjects', 'groups', 'members', 'students', 'families', 'branches', 'institutes', 'platform_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
