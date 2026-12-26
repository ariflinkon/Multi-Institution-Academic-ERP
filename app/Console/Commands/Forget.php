<?php

namespace App\Console\Commands;

use App\Models\Institute;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Removes one restaurant with everything it ever wrote. The ledgers are locked against every other delete. */
class Forget extends Command
{
    protected $signature = 'academy:forget {id : the number of the restaurant} {--yes : do not ask}';

    protected $description = 'Deletes one restaurant and all of its data for good';

    public function handle(): int
    {
        $institute = Institute::findOrFail($this->argument('id'));
        if (! $this->option('yes') && ! $this->confirm("Delete \"$institute->name\" and everything in it?")) {
            return self::FAILURE;
        }
        self::institute($institute);
        $this->info("\"$institute->name\" is gone.");

        return self::SUCCESS;
    }

    public static function institute(Institute $institute): void
    {
        // The books go with their institute: a cascade of MySQL does not wake the locks of single rows. SQLite does, so there they are lifted for a moment.
        DB::transaction(function () use ($institute): void {
            $locks = DB::getDriverName() === 'sqlite' ? DB::table('sqlite_master')->where('type', 'trigger')->where('name', 'like', '%_no_delete')->pluck('sql', 'name') : collect();
            $locks->each(fn (string $sql, string $name) => DB::unprepared("drop trigger $name"));
            DB::table('institutes')->where('id', $institute->id)->delete();
            $locks->each(fn (string $sql) => DB::unprepared($sql));
        });
        Storage::disk('local')->deleteDirectory("files/$institute->id");
        Storage::disk('local')->deleteDirectory("institutes/$institute->uuid");
    }
}
