<?php

namespace Tests\Support;

use App\Support\LocalPreviewDatabaseGuard;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Replays real migration boundaries inside the qualification database's per-test transaction. */
final class HistoricalPublicationFixture
{
    /** Start from the schema immediately before the named migration, not a hybrid of old and new columns. */
    public static function before(string $migration): void
    {
        self::assertIsolatedTransaction();
        $paths = self::paths($migration, inclusive: false);

        // These are the two publication schemas in the disposable test connection.
        // RefreshDatabase rolls this DDL back with the rest of the test.
        DB::statement('DROP SCHEMA committed CASCADE');
        DB::statement('DROP SCHEMA public CASCADE');
        DB::statement('CREATE SCHEMA public');

        self::migrate($paths);
    }

    public static function through(string $migration): void
    {
        self::assertIsolatedTransaction();
        self::migrate(self::paths($migration, inclusive: true));
    }

    public static function current(): void
    {
        self::assertIsolatedTransaction();
        self::migrate();
    }

    /** @return list<string> */
    private static function paths(string $boundary, bool $inclusive): array
    {
        $paths = glob(database_path('migrations/*.php')) ?: [];
        sort($paths, SORT_STRING);
        $index = array_search(database_path('migrations/'.$boundary.'.php'), $paths, true);
        if ($index === false || $index === 0) {
            throw new LogicException('Unknown historical migration boundary.');
        }

        return array_slice($paths, 0, $index + (int) $inclusive);
    }

    /** @param list<string> $paths */
    private static function migrate(array $paths = []): void
    {
        $options = ['--force' => true];
        if ($paths !== []) {
            $options += ['--path' => $paths, '--realpath' => true];
        }

        if (Artisan::call('migrate', $options) !== 0) {
            throw new LogicException('Could not construct the historical migration fixture: '.Artisan::output());
        }
    }

    private static function assertIsolatedTransaction(): void
    {
        LocalPreviewDatabaseGuard::assertDestructiveCommandIsAllowed();

        $identity = DB::selectOne('SELECT current_database() AS database, current_user AS owner');
        if (DB::transactionLevel() < 1 || $identity->database !== $identity->owner
            || preg_match('/\Aconcurrency_[a-f0-9]{32}\z/', $identity->database) !== 1) {
            throw new LogicException('Historical fixtures require the isolated qualification transaction.');
        }
    }
}
