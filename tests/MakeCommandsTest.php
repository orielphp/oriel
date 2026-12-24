<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Exports\Models\Export;
use Oriel\Oriel\Page;

/*
 * The make:oriel-* commands (ADR-0184). Each test writes into its own temporary application path,
 * then loads what was written and asks it to build. Class names are unique per test, since a
 * process keeps the first declaration of a name.
 */

beforeEach(function (): void {
    // Read and cached before the app path moves, which the lookup could not follow.
    app()->getNamespace();

    $this->appPath = sys_get_temp_dir().'/oriel-make-'.bin2hex(random_bytes(6));
    app()->useAppPath($this->appPath);

    $this->loader = function (string $class): void {
        $path = app()->path(str_replace('\\', '/', substr($class, strlen('App\\'))).'.php');

        if (str_starts_with($class, 'App\\') && is_file($path)) {
            require $path;
        }
    };

    spl_autoload_register($this->loader);
});

afterEach(function (): void {
    spl_autoload_unregister($this->loader);
    (new Filesystem)->deleteDirectory($this->appPath);
});

function madeFile(string $relative, string $contents): void
{
    $path = app()->path($relative);
    is_dir(dirname($path)) || mkdir(dirname($path), recursive: true);
    file_put_contents($path, $contents);
}

function madeModel(string $name, string $body = '', string $traits = ''): void
{
    madeFile("Models/{$name}.php", "<?php\n\nnamespace App\\Models;\n\nclass {$name} extends \\Illuminate\\Database\\Eloquent\\Model\n{\n{$traits}\nprotected \$guarded = [];\n{$body}\n}\n");
}

function placeOnEditPage(string $model, string $manager): void
{
    $path = app()->path("Resources/Pages/Edit{$model}.php");
    $content = "\n    protected function content(): array\n    {\n        return [...parent::content(), \\{$manager}::getTable(\$this->getRecord())];\n    }\n}\n";

    file_put_contents($path, substr_replace((string) file_get_contents($path), $content, -3));
}

/** @return list<string> the field names of a built form, or the column names of a table */
function madeNames(array $node): array
{
    return array_values(array_unique(wireNames($node)));
}

it('generates a resource, its pages and requests from the table, and serves them', function (): void {
    Schema::create('mk_authors', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('mk_posts', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('author_id');
        $table->string('title');
        $table->string('contact_email')->nullable();
        $table->string('cover_image')->nullable();
        $table->string('password');
        $table->string('api_token')->nullable();
        $table->text('body')->nullable();
        $table->json('meta')->nullable();
        $table->boolean('published')->default(false);
        $table->integer('views')->default(0);
        $table->decimal('price')->nullable();
        $table->date('due_date')->nullable();
        $table->dateTime('sent_at')->nullable();
        $table->time('opens_at')->nullable();
        $table->enum('status', ['draft', 'live'])->default('draft');
        $table->timestamps();
        $table->softDeletes();
    });
    madeModel('MkAuthor', "protected \$table = 'mk_authors';\npublic \$timestamps = false;");
    madeModel('MkPost', "protected \$table = 'mk_posts';\nprotected \$hidden = ['password'];\nprotected \$casts = ['meta' => 'array'];\npublic function author(): \\Illuminate\\Database\\Eloquent\\Relations\\BelongsTo { return \$this->belongsTo(MkAuthor::class, 'author_id'); }", 'use \Illuminate\Database\Eloquent\SoftDeletes;');

    $this->artisan('make:oriel-cluster', ['name' => 'MkBlog'])->assertSuccessful();
    $this->artisan('make:oriel-resource', ['model' => 'MkPost', '--generate' => true, '--view' => true, '--cluster' => 'MkBlog', '--record-title-attribute' => 'title'])
        ->expectsOutputToContain('\App\Resources\MkPostResource::routes();')
        ->assertSuccessful();

    foreach (['Resources/MkPostResource', 'Resources/Pages/ListMkPosts', 'Resources/Pages/CreateMkPost', 'Resources/Pages/ViewMkPost', 'Resources/Pages/EditMkPost', 'Http/Requests/StoreMkPostRequest', 'Http/Requests/UpdateMkPostRequest', 'Clusters/MkBlog'] as $file) {
        expect(app()->path("{$file}.php"))->toBeFile();
    }

    $resource = 'App\Resources\MkPostResource';
    Route::middleware('web')->group(fn () => $resource::routes());
    $author = 'App\Models\MkAuthor'::create(['name' => 'Ada']);
    $post = 'App\Models\MkPost'::create(['author_id' => $author->getKey(), 'title' => 'First', 'password' => 'x']);

    expect(madeNames($resource::requestForm()->toNode()))->toBe(['author_id', 'title', 'contact_email', 'cover_image', 'body', 'published', 'views', 'price', 'due_date', 'sent_at', 'opens_at', 'status']);

    $columns = file_get_contents(app()->path('Resources/MkPostResource.php'));
    expect($columns)->toContain("TextColumn::make('author.name')", "IconColumn::make('published')", '->toggleable(isToggledHiddenByDefault: true)', 'SoftDeletingScope::class', '$cluster = MkBlog::class')
        ->not->toContain("make('api_token')", "make('meta')", "make('id')");

    foreach (['/mk-blog/mk-posts', '/mk-blog/mk-posts/create', "/mk-blog/mk-posts/{$post->getKey()}", "/mk-blog/mk-posts/{$post->getKey()}/edit"] as $url) {
        expect(inertiaPage($url)['component'])->toBe('OrielPage');
    }

    $this->post('/mk-blog/mk-posts', ['author_id' => $author->getKey(), 'title' => 'Second', 'password' => 'secret', 'status' => 'draft', 'views' => 1])
        ->assertSessionHasNoErrors()->assertRedirect();
    // Asked for on create alone, and still validated and written there.
    expect('App\Models\MkPost'::query()->where('title', 'Second')->value('password'))->toBe('secret');

    $this->put("/mk-blog/mk-posts/{$post->getKey()}", ['author_id' => $author->getKey(), 'title' => '', 'status' => 'draft', 'views' => 1])
        ->assertSessionHasErrors('title')->assertSessionDoesntHaveErrors('password');

    $post->delete();
    expect(inertiaPage("/mk-blog/mk-posts/{$post->getKey()}/edit")['component'])->toBe('OrielPage');
});

it('generates a simple resource that soft deletes on one page', function (): void {
    Schema::create('mk_notes', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->softDeletes();
    });
    madeModel('MkNote', "protected \$table = 'mk_notes';\npublic \$timestamps = false;", 'use \Illuminate\Database\Eloquent\SoftDeletes;');

    $this->artisan('make:oriel-resource', ['model' => 'MkNote', '--simple' => true, '--view' => true, '--soft-deletes' => true, '--generate' => true])->assertSuccessful();

    expect(app()->path('Resources/Pages/ManageMkNotes.php'))->toBeFile()
        ->and(app()->path('Http/Requests'))->not->toBeDirectory()
        ->and(app()->path('Resources/Pages/CreateMkNote.php'))->not->toBeFile()
        ->and(file_get_contents(app()->path('Resources/MkNoteResource.php')))->toContain('TrashedFilter::make()', 'ViewAction::make()', 'DeleteAction::make()', 'RestoreBulkAction::make()');

    $resource = 'App\Resources\MkNoteResource';
    Route::middleware('web')->group(fn () => $resource::routes());
    'App\Models\MkNote'::create(['name' => 'One']);

    expect(array_keys($resource::getPages()))->toBe(['index'])
        ->and(inertiaPage('/mk-notes')['component'])->toBe('OrielPage');
});

it('generates a resource with no flags, keeps an existing request and overwrites only when forced', function (): void {
    madeFile('Domain/MkTag.php', "<?php\n\nnamespace App\\Domain;\n\nclass MkTag extends \\Illuminate\\Database\\Eloquent\\Model {}\n");
    madeFile('Http/Requests/Blog/StoreMkTagRequest.php', "<?php\n\n// mine\n");
    $arguments = ['model' => 'Blog/MkTagResource', '--model-namespace' => 'App\Domain'];

    $this->artisan('make:oriel-resource', $arguments)->expectsOutputToContain('Kept the existing')->assertSuccessful();

    $path = app()->path('Resources/Blog/MkTagResource.php');
    expect(file_get_contents($path))->toContain('namespace App\Resources\Blog;', 'use App\Domain\Blog\MkTag;', "TextColumn::make('id')");

    file_put_contents($path, '<?php // edited');
    $this->artisan('make:oriel-resource', $arguments)->expectsOutputToContain('already exists')->assertFailed();
    expect(file_get_contents($path))->toBe('<?php // edited');

    $this->artisan('make:oriel-resource', [...$arguments, '--force' => true])->assertSuccessful();
    expect(file_get_contents($path))->toContain('class MkTagResource extends Resource')
        ->and(file_get_contents(app()->path('Http/Requests/Blog/StoreMkTagRequest.php')))->toBe("<?php\n\n// mine\n");
});

it('builds the resource a model without --generate gets', function (): void {
    madeModel('MkTable');

    $this->artisan('make:oriel-resource', ['model' => 'MkTable'])->assertSuccessful();

    $resource = 'App\Resources\MkTableResource';
    Schema::create('mk_tables', fn (Blueprint $table) => $table->id());
    Route::middleware('web')->group(fn () => $resource::routes());

    expect($resource::requestForm()->getComponents())->toBe([])
        ->and(inertiaPage('/mk-tables')['component'])->toBe('OrielPage')
        ->and(inertiaPage('/mk-tables/create')['component'])->toBe('OrielPage');
});

it('writes nothing when --generate has no model or table to read', function (string $command): void {
    madeModel('MkGhost');

    $this->artisan($command, ['model' => 'MkGhost', '--generate' => true])->expectsOutputToContain('mk_ghosts')->assertFailed();
    $this->artisan($command, ['model' => 'MkNobody', '--generate' => true])->expectsOutputToContain('does not exist')->assertFailed();

    expect(app()->path('Resources'))->not->toBeDirectory()
        ->and(app()->path('Exports'))->not->toBeDirectory()
        ->and(app()->path('Imports'))->not->toBeDirectory();
})->with(['resource' => 'make:oriel-resource', 'exporter' => 'make:oriel-exporter', 'importer' => 'make:oriel-importer']);

it('generates a relation manager that associates, soft deletes and validates its writes', function (): void {
    Schema::create('mk_projects', fn (Blueprint $table) => $table->id());
    Schema::create('mk_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('mk_project_id')->nullable();
        $table->string('title');
        $table->softDeletes();
    });
    madeModel('MkTask', "protected \$table = 'mk_tasks';\npublic \$timestamps = false;", 'use \Illuminate\Database\Eloquent\SoftDeletes;');
    madeModel('MkProject', "protected \$table = 'mk_projects';\npublic \$timestamps = false;\npublic function tasks(): \\Illuminate\\Database\\Eloquent\\Relations\\HasMany { return \$this->hasMany(MkTask::class); }");

    $this->artisan('make:oriel-resource', ['model' => 'MkProject'])->assertSuccessful();
    $this->artisan('make:oriel-relation-manager', ['resource' => 'MkProjectResource', 'relationship' => 'tasks', 'recordTitleAttribute' => 'title', '--generate' => true, '--view' => true, '--associate' => true])
        ->expectsOutputToContain('TasksRelationManager::routes(\App\Resources\MkProjectResource::class);')
        ->assertSuccessful();

    $manager = 'App\Resources\RelationManagers\TasksRelationManager';
    $source = file_get_contents(app()->path('Resources/RelationManagers/TasksRelationManager.php'));
    expect($source)->toContain('->associateAction()', '->dissociateBulkAction()', '->viewAction()', '->restoreAction()', 'TrashedFilter::make()')
        ->not->toContain('mk_project_id')
        ->and(app()->path('Http/Requests/StoreMkProjectTaskRequest.php'))->toBeFile();

    // The step the command prints: place the table on the edit page. Before routes(), which loads it.
    placeOnEditPage('MkProject', $manager);

    $resource = 'App\Resources\MkProjectResource';
    Route::middleware('web')->group(function () use ($resource, $manager): void {
        $resource::routes();
        $manager::routes($resource);
    });
    $project = 'App\Models\MkProject'::create([]);

    expect(madeNames(inertiaPage("/mk-projects/{$project->getKey()}/edit")['props']['envelope']))->toContain('title');

    $this->post("/mk-projects/{$project->getKey()}/tasks", ['title' => ''])->assertSessionHasErrors('title');
    $this->post("/mk-projects/{$project->getKey()}/tasks", ['title' => 'Ship'])->assertSessionHasNoErrors();

    expect($project->tasks()->pluck('title')->all())->toBe(['Ship']);
});

it('generates a relation manager that attaches, and refuses a flag the relationship cannot take', function (): void {
    Schema::create('mk_users', fn (Blueprint $table) => $table->id());
    madeModel('MkRole');
    madeModel('MkUser', "public \$timestamps = false;\npublic function roles(): \\Illuminate\\Database\\Eloquent\\Relations\\BelongsToMany { return \$this->belongsToMany(MkRole::class); }");
    Schema::create('mk_roles', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('mk_role_mk_user', function (Blueprint $table): void {
        $table->foreignId('mk_user_id');
        $table->foreignId('mk_role_id');
    });
    $arguments = ['resource' => 'MkUser', 'relationship' => 'roles', 'recordTitleAttribute' => 'name'];

    $this->artisan('make:oriel-relation-manager', [...$arguments, '--associate' => true])->assertFailed();
    $this->artisan('make:oriel-relation-manager', [...$arguments, '--attach' => true])->assertSuccessful();

    $manager = 'App\Resources\RelationManagers\RolesRelationManager';
    $this->artisan('make:oriel-resource', ['model' => 'MkUser'])->assertSuccessful();
    placeOnEditPage('MkUser', $manager);
    Route::middleware('web')->group(function () use ($manager): void {
        'App\Resources\MkUserResource'::routes();
        $manager::routes('App\Resources\MkUserResource');
    });
    $user = 'App\Models\MkUser'::create([]);

    expect(madeNames(inertiaPage("/mk-users/{$user->getKey()}/edit")['props']['envelope']))->toContain('name')
        ->and(file_get_contents(app()->path('Resources/RelationManagers/RolesRelationManager.php')))->toContain('->attachAction()', '->detachBulkAction()');
});

it('generates a page in a cluster and draws it', function (): void {
    $this->artisan('make:oriel-cluster', ['name' => 'MkSettings'])->assertSuccessful();
    $this->artisan('make:oriel-page', ['name' => 'Account/MkProfilePage', '--cluster' => 'MkSettings'])
        ->expectsOutputToContain("Page::route('/mk-profile'")
        ->assertSuccessful();

    $page = 'App\Pages\Account\MkProfilePage';
    Page::route('/mk-profile', $page);

    expect(inertiaPage('/mk-profile')['component'])->toBe('OrielPage')
        ->and('App\Clusters\MkSettings'::getSlug())->toBe('mk-settings');

    $this->artisan('make:oriel-page', ['name' => 'Account/MkProfilePage'])->assertFailed();
    $this->artisan('make:oriel-page', ['name' => 'Account/MkProfilePage', '--force' => true])->assertSuccessful();
    $this->artisan('make:oriel-cluster', ['name' => 'MkSettings'])->assertFailed();
    $this->artisan('make:oriel-cluster', ['name' => 'MkSettings', '--force' => true])->assertSuccessful();
    $this->artisan('make:oriel-page', ['name' => 'Page'])->assertFailed();
});

it('asks for a missing name', function (): void {
    $this->artisan('make:oriel-cluster')->expectsQuestion('What is the name?', 'MkAsked')->assertSuccessful();

    expect(app()->path('Clusters/MkAsked.php'))->toBeFile();
});

it('generates an exporter and an importer from the table', function (): void {
    Schema::create('mk_orders', function (Blueprint $table): void {
        $table->id();
        $table->string('sku');
        $table->string('email')->nullable();
        $table->string('status');
        $table->integer('total');
        $table->json('lines')->nullable();
        $table->string('api_token')->nullable();
        $table->string('password')->nullable();
        $table->timestamps();
    });
    madeFile('Enums/MkStatus.php', "<?php\n\nnamespace App\\Enums;\n\nenum MkStatus: string\n{\n    case New = 'new';\n}\n");
    madeModel('MkOrder', "protected \$table = 'mk_orders';\nprotected \$casts = ['status' => \\App\\Enums\\MkStatus::class, 'lines' => 'array'];");

    $this->artisan('make:oriel-exporter', ['model' => 'MkOrder', '--generate' => true])->assertSuccessful();
    $this->artisan('make:oriel-importer', ['model' => 'MkOrder', '--generate' => true])->assertSuccessful();

    $exporter = 'App\Exports\MkOrderExporter';
    $importer = 'App\Imports\MkOrderImporter';
    $names = static fn (array $columns): array => array_map(static fn ($column): string => $column->getName(), $columns);

    expect($names($exporter::getColumns()))->toBe(['id', 'sku', 'email', 'status', 'total', 'lines', 'created_at', 'updated_at'])
        ->and($names($importer::getColumns()))->toBe(['sku', 'email', 'status', 'total', 'password'])
        ->and($exporter::getModel())->toBe('App\Models\MkOrder')
        ->and((new ReflectionClass($importer))->newInstanceWithoutConstructor()->resolveRecord())->toBeInstanceOf('App\Models\MkOrder');

    $export = new Export(['total_rows' => 3, 'successful_rows' => 2]);
    expect($exporter::getCompletedNotificationBody($export))->toBe('Your mk order export has completed and 2 rows exported. 1 row failed to export.');
});

it('generates an empty exporter and importer without --generate', function (string $command, string $directory, string $suffix): void {
    madeFile('Shop/MkEmpty.php', "<?php\n\nnamespace App\\Shop;\n\nclass MkEmpty extends \\Illuminate\\Database\\Eloquent\\Model {}\n");

    $this->artisan($command, ['model' => "MkEmpty{$suffix}", '--model-namespace' => 'App\Shop'])->assertSuccessful();
    $this->artisan($command, ['model' => 'MkEmpty', '--model-namespace' => 'App\Shop'])->assertFailed();
    $this->artisan($command, ['model' => 'MkEmpty', '--model-namespace' => 'App\Shop', '--force' => true])->assertSuccessful();

    $class = "App\\{$directory}\\MkEmpty{$suffix}";

    expect($class::getColumns())->toBe([]);
})->with(['exporter' => ['make:oriel-exporter', 'Exports', 'Exporter'], 'importer' => ['make:oriel-importer', 'Imports', 'Importer']]);
