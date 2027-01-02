<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ImportDataCommandTest extends TestCase
{
    private string $tmp;
    private string $dataFile;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir() . '/laravel-api-import-' . uniqid();
        mkdir($this->tmp, 0777, true);
        $this->dataFile = $this->tmp . '/data.php';

        DB::statement('PRAGMA foreign_keys = ON');
        Schema::create('import_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->string('path')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedInteger('level')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('lang')->default('zh_CN');
            $table->text('children')->nullable();
            $table->timestamps();
            $table->unique(['code', 'lang']);
            $table->foreign('parent_id')->references('id')->on('import_categories');
        });
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tmp);

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $config
     */
    private function writeFile(array $config, string $dataBody): void
    {
        $configCode = var_export($config, true);
        file_put_contents($this->dataFile, "<?php\n\nreturn ['config' => {$configCode}, 'data' => {$dataBody}];\n");
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function baseConfig(array $extra = []): array
    {
        return array_merge(['table' => 'import_categories', 'unique' => ['code']], $extra);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function runCommand(array $options = []): \Illuminate\Testing\PendingCommand
    {
        return $this->artisan('api:import-data', array_merge(['file' => $this->dataFile], $options));
    }

    public function test_inserts_and_updates_by_unique_field(): void
    {
        $config = $this->baseConfig(['delete_missing' => false]);
        $this->writeFile($config, "[
            ['code' => 'A', 'name' => 'Alpha'],
            ['code' => 'B', 'name' => 'Beta'],
        ]");

        $this->runCommand()
            ->expectsOutputToContain('Import complete: 2 inserted, 0 updated, 0 deleted.')
            ->assertSuccessful();

        $this->assertSame(
            [['code' => 'A', 'name' => 'Alpha'], ['code' => 'B', 'name' => 'Beta']],
            DB::table('import_categories')->orderBy('id')->get(['code', 'name'])
                ->map(fn ($row): array => ['code' => $row->code, 'name' => $row->name])->all()
        );

        // Identical data still counts as an update (never as "missing").
        $this->runCommand()
            ->expectsOutputToContain('Import complete: 0 inserted, 2 updated, 0 deleted.')
            ->assertSuccessful();

        $this->writeFile($config, "[['code' => 'A', 'name' => 'Alpha Updated']]");
        $this->runCommand()
            ->expectsOutputToContain('Import complete: 0 inserted, 1 updated, 0 deleted.')
            ->assertSuccessful();

        $this->assertSame('Alpha Updated', DB::table('import_categories')->where('code', 'A')->value('name'));
        $this->assertSame('Beta', DB::table('import_categories')->where('code', 'B')->value('name'));
    }

    public function test_supports_multiple_unique_fields(): void
    {
        $this->writeFile($this->baseConfig(['unique' => ['code', 'lang']]), "[
            ['code' => 'A', 'lang' => 'zh_CN', 'name' => '中文'],
            ['code' => 'A', 'lang' => 'en', 'name' => 'English'],
        ]");

        $this->runCommand()
            ->expectsOutputToContain('2 inserted, 0 updated, 0 deleted')
            ->assertSuccessful();

        $this->writeFile($this->baseConfig(['unique' => ['code', 'lang']]), "[
            ['code' => 'A', 'lang' => 'en', 'name' => 'English Updated'],
            ['code' => 'A', 'lang' => 'zh_CN', 'name' => '中文'],
        ]");

        $this->runCommand()
            ->expectsOutputToContain('0 inserted, 2 updated, 0 deleted')
            ->assertSuccessful();

        $this->assertSame('中文', DB::table('import_categories')->where('lang', 'zh_CN')->value('name'));
        $this->assertSame('English Updated', DB::table('import_categories')->where('lang', 'en')->value('name'));
    }

    public function test_update_columns_can_be_restricted_or_disabled(): void
    {
        $this->writeFile($this->baseConfig(), "[['code' => 'A', 'name' => 'Alpha', 'slug' => 'old-slug']]");
        $this->runCommand()->assertSuccessful();

        $this->writeFile($this->baseConfig(['update' => ['name']]), "[['code' => 'A', 'name' => 'New Name', 'slug' => 'new-slug']]");
        $this->runCommand()
            ->expectsOutputToContain('0 inserted, 1 updated, 0 deleted')
            ->assertSuccessful();

        $this->assertSame('New Name', DB::table('import_categories')->value('name'));
        $this->assertSame('old-slug', DB::table('import_categories')->value('slug'));

        $this->writeFile($this->baseConfig(['update' => []]), "[['code' => 'A', 'name' => 'Ignored', 'slug' => 'ignored']]");
        $this->runCommand()
            ->expectsOutputToContain('0 inserted, 1 updated, 0 deleted')
            ->assertSuccessful();

        $this->assertSame('New Name', DB::table('import_categories')->value('name'));
    }

    public function test_delete_missing_removes_unmatched_rows(): void
    {
        $this->writeFile($this->baseConfig(), "[
            ['code' => 'A', 'name' => 'Alpha'],
            ['code' => 'B', 'name' => 'Beta'],
        ]");
        $this->runCommand()->assertSuccessful();

        // A matches with identical data (still treated as updated), B is absent -> deleted, C is inserted.
        $this->writeFile($this->baseConfig(['delete_missing' => true]), "[
            ['code' => 'A', 'name' => 'Alpha'],
            ['code' => 'C', 'name' => 'Gamma'],
        ]");

        $this->runCommand()
            ->expectsOutputToContain('Import complete: 1 inserted, 1 updated, 1 deleted.')
            ->assertSuccessful();

        $this->assertSame(
            ['A', 'C'],
            DB::table('import_categories')->orderBy('id')->pluck('code')->all()
        );
    }

    public function test_delete_missing_can_be_overridden_by_cli_options(): void
    {
        $this->writeFile($this->baseConfig(), "[['code' => 'A', 'name' => 'Alpha']]");
        $this->runCommand()->assertSuccessful();

        $this->writeFile($this->baseConfig(), "[['code' => 'B', 'name' => 'Beta']]");

        $this->runCommand(['--delete-missing' => true])
            ->expectsOutputToContain('1 inserted, 0 updated, 1 deleted')
            ->assertSuccessful();
        $this->assertSame(['B'], DB::table('import_categories')->pluck('code')->all());

        $this->runCommand(['--delete-missing' => true])
            ->expectsOutputToContain('0 inserted, 1 updated, 0 deleted')
            ->assertSuccessful();

        // --no-delete-missing overrides config delete_missing=true.
        $this->writeFile($this->baseConfig(['delete_missing' => true]), "[['code' => 'C', 'name' => 'Gamma']]");
        $this->runCommand(['--no-delete-missing' => true])
            ->expectsOutputToContain('1 inserted, 0 updated, 0 deleted')
            ->assertSuccessful();
        $this->assertSame(['B', 'C'], DB::table('import_categories')->orderBy('id')->pluck('code')->all());

        $this->writeFile($this->baseConfig(), "[['code' => 'C', 'name' => 'Gamma']]");
        $this->runCommand(['--delete-missing' => true, '--no-delete-missing' => true])
            ->expectsOutputToContain('Use either --delete-missing or --no-delete-missing')
            ->assertFailed();
    }

    public function test_delete_missing_deletes_children_before_parents(): void
    {
        $config = $this->baseConfig([
            'parent_column' => 'parent_id',
            'delete_missing' => true,
        ]);
        $this->writeFile($config, "[
            ['code' => 'ROOT', 'name' => 'Root', 'children' => [
                ['code' => 'C1', 'name' => 'First', 'children' => [
                    ['code' => 'C1A', 'name' => 'Grandchild'],
                ]],
            ]],
        ]");
        $this->runCommand()->assertSuccessful();
        $this->assertSame(3, DB::table('import_categories')->count());

        // Keep only ROOT and replace its child tree; the two old descendants must be deleted child-first.
        $this->writeFile($config, "[
            ['code' => 'ROOT', 'name' => 'Root', 'children' => [
                ['code' => 'NEW', 'name' => 'Replacement'],
            ]],
        ]");

        $this->runCommand()
            ->expectsOutputToContain('1 inserted, 1 updated, 2 deleted')
            ->assertSuccessful();

        $this->assertSame(['ROOT', 'NEW'], DB::table('import_categories')->orderBy('id')->pluck('code')->all());
    }

    public function test_immutable_primary_key_cannot_be_changed(): void
    {
        $config = $this->baseConfig(['delete_missing' => false]);
        $this->writeFile($config, "[
            ['code' => 'A', 'name' => 'Alpha'],
            ['code' => 'B', 'name' => 'Beta'],
        ]");
        $this->runCommand()->assertSuccessful();

        $idA = (int) DB::table('import_categories')->where('code', 'A')->value('id');
        $idB = (int) DB::table('import_categories')->where('code', 'B')->value('id');

        // Changing id of an existing row must abort the whole import.
        $this->writeFile($this->baseConfig(), "[
            ['id' => {$idA}, 'code' => 'A', 'name' => 'Changed A'],
            ['id' => 9999, 'code' => 'B', 'name' => 'Changed B'],
        ]");

        $this->runCommand()
            ->expectsOutputToContain('Cannot change immutable field [id]')
            ->assertFailed();

        $this->assertSame('Alpha', DB::table('import_categories')->where('code', 'A')->value('name'));
        $this->assertSame($idB, (int) DB::table('import_categories')->where('code', 'B')->value('id'));

        // Providing the same primary key is allowed and cannot be replaced via update columns.
        $this->writeFile($this->baseConfig(['update' => ['name', 'id'], 'delete_missing' => false]), "[
            ['id' => {$idA}, 'code' => 'A', 'name' => 'Updated A'],
        ]");
        $this->runCommand()
            ->expectsOutputToContain('0 inserted, 1 updated, 0 deleted')
            ->assertSuccessful();
        $this->assertSame($idA, (int) DB::table('import_categories')->where('code', 'A')->value('id'));
        $this->assertSame('Updated A', DB::table('import_categories')->where('code', 'A')->value('name'));
    }

    public function test_immutable_fields_and_primary_key_are_configurable(): void
    {
        config()->set('database.connections.alt', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        DB::connection('alt')->statement('PRAGMA foreign_keys = ON');
        Schema::connection('alt')->create('items', function (Blueprint $table): void {
            $table->id();
            $table->string('uid');
            $table->string('code');
            $table->string('name')->nullable();
        });

        $config = [
            'table' => 'items',
            'connection' => 'alt',
            'unique' => ['code'],
            'primary_key' => 'uid',
            'immutable' => ['uid', 'code'],
        ];
        $this->writeFile($config, "[
            ['uid' => 'U1', 'code' => 'A', 'name' => 'Alpha'],
        ]");
        $this->runCommand()->assertSuccessful();
        $this->assertSame('Alpha', DB::connection('alt')->table('items')->where('code', 'A')->value('name'));

        // "uid" is the configured primary key and must not be changed.
        $this->writeFile($config, "[
            ['uid' => 'U2', 'code' => 'A', 'name' => 'Changed'],
        ]");
        $this->runCommand()
            ->expectsOutputToContain('Cannot change immutable field [uid]')
            ->assertFailed();

        $this->assertSame('Alpha', DB::connection('alt')->table('items')->where('code', 'A')->value('name'));
    }

    public function test_flattens_tree_and_resolves_parent_ids_and_order(): void
    {
        $config = $this->baseConfig([
            'parent_column' => 'parent_id',
            'level_column' => 'level',
            'path_column' => 'path',
            'sort_column' => 'sort_order',
        ]);
        $this->writeFile($config, "[
            ['code' => 'ROOT', 'name' => 'Root', 'children' => [
                ['code' => 'C1', 'name' => 'First', 'children' => [
                    ['code' => 'C1A', 'name' => 'Grandchild'],
                ]],
                ['code' => 'C2', 'name' => 'Second'],
            ]],
        ]");

        $this->runCommand()
            ->expectsOutputToContain('4 inserted, 0 updated, 0 deleted')
            ->assertSuccessful();

        $rows = DB::table('import_categories')->orderBy('id')->get()->keyBy('code');
        $this->assertNull($rows['ROOT']->parent_id);
        $this->assertSame(0, $rows['ROOT']->level);
        $this->assertSame('ROOT', $rows['ROOT']->path);
        $this->assertSame($rows['ROOT']->id, $rows['C1']->parent_id);
        $this->assertSame('ROOT/C1', $rows['C1']->path);
        $this->assertSame(0, $rows['C1']->sort_order);
        $this->assertSame($rows['C1']->id, $rows['C1A']->parent_id);
        $this->assertSame('ROOT/C1/C1A', $rows['C1A']->path);
        $this->assertSame($rows['ROOT']->id, $rows['C2']->parent_id);
        $this->assertSame(1, $rows['C2']->sort_order);

        $this->runCommand()
            ->expectsOutputToContain('0 inserted, 4 updated, 0 deleted')
            ->assertSuccessful();
        $this->assertSame(4, DB::table('import_categories')->count());
        $this->assertSame($rows['C1']->id, DB::table('import_categories')->where('code', 'C1A')->value('parent_id'));
    }

    public function test_computed_fields_and_cycle_detection(): void
    {
        $code = var_export($this->baseConfig([
            'parent_column' => 'parent_id',
            'path_column' => 'path',
            'computed' => [
                'slug' => ['slug', '{name}'],
                'path' => ['trim', '{_parent_path}/{code}', '/'],
            ],
        ]), true);
        file_put_contents($this->dataFile, <<<PHP
<?php

\$cfg = {$code};
\$cfg['computed']['lang'] = fn (array \$row, array \$meta): string => \$meta['depth'] === 0 ? 'zh_CN' : 'en';

return ['config' => \$cfg, 'data' => [
    ['code' => 'ROOT', 'name' => 'Root Name', 'children' => [
        ['code' => 'CHILD', 'name' => 'Child Name'],
    ]],
]];
PHP);

        $this->runCommand()
            ->expectsOutputToContain('2 inserted, 0 updated, 0 deleted')
            ->assertSuccessful();

        $root = DB::table('import_categories')->where('code', 'ROOT')->first();
        $child = DB::table('import_categories')->where('code', 'CHILD')->first();
        $this->assertSame('root-name', $root->slug);
        $this->assertSame('ROOT', $root->path);
        $this->assertSame('zh_CN', $root->lang);
        $this->assertSame('child-name', $child->slug);
        $this->assertSame('ROOT/CHILD', $child->path);
        $this->assertSame('en', $child->lang);
        $this->assertSame($root->id, $child->parent_id);

        $this->writeFile(
            $this->baseConfig(['computed' => ['slug' => '{path}', 'path' => '{slug}']]),
            "[['code' => 'X', 'name' => 'X']]"
        );
        $this->runCommand()
            ->expectsOutputToContain('Cyclic computed field dependency')
            ->assertFailed();
    }

    public function test_dry_run_reports_actions_without_writing(): void
    {
        $this->writeFile($this->baseConfig(['delete_missing' => true]), "[
            ['code' => 'A', 'name' => 'First'],
            ['code' => 'A', 'name' => 'Second'],
        ]");

        $this->runCommand(['--dry-run' => true])
            ->expectsOutputToContain('Dry run complete: 1 inserted, 1 updated, 0 deleted.')
            ->assertSuccessful();
        $this->assertSame(0, DB::table('import_categories')->count());

        $this->runCommand()->assertSuccessful();
        $this->assertSame('Second', DB::table('import_categories')->value('name'));

        $this->writeFile($this->baseConfig(['delete_missing' => true]), "[['code' => 'A', 'name' => 'Second']]");
        $this->runCommand(['--dry-run' => true])
            ->expectsOutputToContain('Dry run complete: 0 inserted, 1 updated, 0 deleted.')
            ->assertSuccessful();
        $this->assertSame(1, DB::table('import_categories')->count());

        $this->writeFile($this->baseConfig(['delete_missing' => true]), "[['code' => 'B', 'name' => 'Other']]");
        $this->runCommand(['--dry-run' => true])
            ->expectsOutputToContain('Dry run complete: 1 inserted, 0 updated, 1 deleted.')
            ->assertSuccessful();
        $this->assertSame(['A'], DB::table('import_categories')->pluck('code')->all());
    }

    public function test_transaction_rolls_back_on_invalid_row(): void
    {
        $this->writeFile($this->baseConfig(), "[
            ['code' => 'VALID', 'name' => 'Ok'],
            ['name' => 'Missing code'],
        ]");

        $this->runCommand()
            ->expectsOutputToContain('Missing or invalid unique field [code]')
            ->assertFailed();

        $this->assertSame(0, DB::table('import_categories')->count());
    }

    public function test_rejects_invalid_files_and_config(): void
    {
        $this->runCommand(['file' => $this->tmp . '/missing.php'])
            ->expectsOutputToContain('does not exist')
            ->assertFailed();

        file_put_contents($this->dataFile, '<?php return "not an array";');
        $this->runCommand()
            ->expectsOutputToContain('must return an array')
            ->assertFailed();

        file_put_contents($this->dataFile, '<?php return ["config" => []];');
        $this->runCommand()
            ->expectsOutputToContain('must return a "data" array')
            ->assertFailed();

        $this->writeFile(['table' => 'import_categories'], '[]');
        $this->runCommand()
            ->expectsOutputToContain('requires at least one "unique" field')
            ->assertFailed();
    }

    public function test_custom_children_key_and_max_depth_guard(): void
    {
        $this->writeFile($this->baseConfig(['children_key' => 'items']), "[
            ['code' => 'A', 'name' => 'A', 'items' => [
                ['code' => 'B', 'name' => 'B', 'items' => [
                    ['code' => 'C', 'name' => 'C'],
                ]],
            ]],
        ]");

        $this->runCommand()
            ->expectsOutputToContain('3 inserted')
            ->assertSuccessful();
        $this->assertSame(['A', 'B', 'C'], DB::table('import_categories')->orderBy('id')->pluck('code')->all());

        $this->writeFile($this->baseConfig(['children_key' => 'items', 'max_depth' => 1]), "[
            ['code' => 'A', 'items' => [
                ['code' => 'B', 'items' => [['code' => 'C']]],
            ]],
        ]");
        $this->runCommand()
            ->expectsOutputToContain('exceeds max_depth=1')
            ->assertFailed();
    }

    public function test_primary_key_is_detected_from_database_schema(): void
    {
        Schema::create('import_nodes', function (Blueprint $table): void {
            $table->increments('node_id');
            $table->string('code')->unique();
            $table->string('name')->nullable();
        });

        $config = ['table' => 'import_nodes', 'unique' => ['code']];
        $this->writeFile($config, "[
            ['code' => 'A', 'name' => 'Alpha'],
            ['code' => 'B', 'name' => 'Beta'],
        ]");
        $this->runCommand()
            ->expectsOutputToContain('2 inserted, 0 updated, 0 deleted')
            ->assertSuccessful();

        $idA = (int) DB::table('import_nodes')->where('code', 'A')->value('node_id');

        // Detected primary key is immutable by default.
        $this->writeFile($config, "[
            ['node_id' => {$idA}, 'code' => 'A', 'name' => 'Changed'],
            ['node_id' => 9999, 'code' => 'B', 'name' => 'Changed B'],
        ]");
        $this->runCommand()
            ->expectsOutputToContain('Cannot change immutable field [node_id]')
            ->assertFailed();

        // delete_missing uses the detected primary key.
        $this->writeFile($config, "[['code' => 'A', 'name' => 'Alpha']]");
        $this->runCommand()
            ->expectsOutputToContain('0 inserted, 1 updated, 1 deleted')
            ->assertSuccessful();
        $this->assertSame(['A'], DB::table('import_nodes')->pluck('code')->all());
    }

    public function test_composite_or_missing_primary_key_requires_explicit_configuration(): void
    {
        Schema::create('import_composite', function (Blueprint $table): void {
            $table->string('tenant');
            $table->string('code');
            $table->primary(['tenant', 'code']);
        });
        $this->writeFile(['table' => 'import_composite', 'unique' => ['code']], "[['code' => 'A']]");
        $this->runCommand()
            ->expectsOutputToContain('composite primary key [tenant, code]')
            ->assertFailed();

        Schema::create('import_no_pk', function (Blueprint $table): void {
            $table->string('code');
            $table->string('name')->nullable();
        });
        $this->writeFile(['table' => 'import_no_pk', 'unique' => ['code']], "[['code' => 'A']]");
        $this->runCommand()
            ->expectsOutputToContain('Cannot detect primary key for table [import_no_pk]')
            ->assertFailed();

        // Explicit primary_key makes the same table usable.
        $this->writeFile(
            ['table' => 'import_no_pk', 'unique' => ['code'], 'primary_key' => 'code'],
            "[['code' => 'A', 'name' => 'Alpha']]"
        );
        $this->runCommand()
            ->expectsOutputToContain('1 inserted, 0 updated, 0 deleted')
            ->assertSuccessful();
    }

    public function test_timestamps_default_enabled_and_only_touch_existing_columns(): void
    {
        Schema::create('import_plain', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->string('name')->nullable();
        });
        $this->writeFile(['table' => 'import_plain', 'unique' => ['code']], "[['code' => 'A', 'name' => 'Alpha']]");
        $this->runCommand()
            ->expectsOutputToContain('1 inserted, 0 updated, 0 deleted')
            ->assertSuccessful();

        Schema::create('import_timed', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->string('name')->nullable();
            $table->timestamps();
        });
        $config = ['table' => 'import_timed', 'unique' => ['code']];
        $this->writeFile($config, "[['code' => 'A', 'name' => 'Alpha']]");
        $this->runCommand()->assertSuccessful();

        $row = DB::table('import_timed')->where('code', 'A')->first();
        $this->assertNotNull($row->created_at);
        $this->assertNotNull($row->updated_at);

        DB::table('import_timed')->where('code', 'A')->update([
            'created_at' => '2020-01-01 00:00:00',
            'updated_at' => '2020-01-01 00:00:00',
        ]);
        $this->writeFile($config, "[['code' => 'A', 'name' => 'Alpha Updated']]");
        $this->runCommand()->assertSuccessful();

        $row = DB::table('import_timed')->where('code', 'A')->first();
        $this->assertSame('2020-01-01 00:00:00', $row->created_at);
        $this->assertNotSame('2020-01-01 00:00:00', $row->updated_at);

        $this->writeFile($config + ['timestamps' => false], "[['code' => 'B', 'name' => 'Beta']]");
        $this->runCommand()->assertSuccessful();
        $this->assertNull(DB::table('import_timed')->where('code', 'B')->value('created_at'));
        $this->assertNull(DB::table('import_timed')->where('code', 'B')->value('updated_at'));
    }

    public function test_soft_delete_table_soft_deletes_and_restores_rows(): void
    {
        Schema::create('import_soft', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('name')->nullable();
            $table->softDeletes();
        });

        $config = ['table' => 'import_soft', 'unique' => ['code']];
        $this->writeFile($config, "[
            ['code' => 'A', 'name' => 'Alpha'],
            ['code' => 'B', 'name' => 'Beta'],
        ]");
        $this->runCommand()->assertSuccessful();
        $this->assertSame(2, DB::table('import_soft')->whereNull('deleted_at')->count());

        // Missing row is soft-deleted instead of physically removed.
        $this->writeFile($config, "[['code' => 'A', 'name' => 'Alpha Updated']]");
        $this->runCommand()
            ->expectsOutputToContain('0 inserted, 1 updated, 1 deleted')
            ->assertSuccessful();
        $this->assertSame(2, DB::table('import_soft')->count());
        $this->assertNotNull(DB::table('import_soft')->where('code', 'B')->value('deleted_at'));
        $this->assertNull(DB::table('import_soft')->where('code', 'A')->value('deleted_at'));

        // Already soft-deleted rows are not processed again.
        $this->runCommand()
            ->expectsOutputToContain('0 inserted, 1 updated, 0 deleted')
            ->assertSuccessful();

        // Reappearing row is restored and updated.
        $this->writeFile($config, "[
            ['code' => 'A', 'name' => 'Alpha Updated'],
            ['code' => 'B', 'name' => 'Beta Restored'],
        ]");
        $this->runCommand()
            ->expectsOutputToContain('0 inserted, 2 updated, 0 deleted')
            ->assertSuccessful();
        $this->assertSame('Beta Restored', DB::table('import_soft')->where('code', 'B')->value('name'));
        $this->assertNull(DB::table('import_soft')->where('code', 'B')->value('deleted_at'));

        // soft_delete => false forces hard deletes even on a soft-delete table.
        $this->writeFile($config + ['soft_delete' => false], "[['code' => 'A', 'name' => 'Alpha Updated']]");
        $this->runCommand()
            ->expectsOutputToContain('0 inserted, 1 updated, 1 deleted')
            ->assertSuccessful();
        $this->assertSame(1, DB::table('import_soft')->count());
    }

    public function test_soft_delete_column_override_and_dry_run(): void
    {
        $this->writeFile(
            $this->baseConfig(['soft_delete' => true]),
            "[['code' => 'A', 'name' => 'Alpha']]"
        );
        $this->runCommand()
            ->expectsOutputToContain('requires a [deleted_at] column')
            ->assertFailed();

        Schema::create('import_soft_dry', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->softDeletes();
        });
        $config = ['table' => 'import_soft_dry', 'unique' => ['code']];
        $this->writeFile($config, "[['code' => 'A']]");
        $this->runCommand()->assertSuccessful();

        $this->writeFile($config, "[['code' => 'B']]");
        $this->runCommand(['--dry-run' => true])
            ->expectsOutputToContain('Dry run complete: 1 inserted, 0 updated, 1 deleted.')
            ->assertSuccessful();
        $this->assertSame(['A'], DB::table('import_soft_dry')->pluck('code')->all());
    }
}
