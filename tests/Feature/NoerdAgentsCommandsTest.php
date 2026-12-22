<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Noerd\Agents\Tests\TestCase;
use Noerd\Models\NoerdApp;
use Symfony\Component\Yaml\Yaml;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Stands in for noerd:install, which would publish into the host and migrate.
 */
class ZzFakeNoerdInstallForAgents extends Command
{
    protected $signature = 'noerd:install
                            {--force}
                            {--migrate}
                            {--build}
                            {--demo}
                            {--no-demo}';

    public function handle(): int
    {
        File::put(config_path('noerd.php'), "<?php\n\nreturn [];\n");

        return self::SUCCESS;
    }
}

function zzMarkNoerdInstalled(): void
{
    File::put(config_path('noerd.php'), "<?php\n\nreturn [];\n");
}

beforeEach(function (): void {
    $this->originalBasePath = $this->app->basePath();
    $this->hostPath = storage_path('framework/testing/zz-agents-commands-' . getmypid());

    File::deleteDirectory($this->hostPath);
    File::ensureDirectoryExists($this->hostPath . '/config');

    $this->app->setBasePath($this->hostPath);
});

afterEach(function (): void {
    $this->app->setBasePath($this->originalBasePath);
    File::deleteDirectory($this->hostPath);
});

it('refuses to update while noerd itself is not installed', function (): void {
    $this->artisan('noerd:update-agents')
        ->expectsOutputToContain('Noerd base package has not been installed yet.')
        ->assertFailed();
});

it('installs noerd itself first when it is missing', function (): void {
    $this->app[Kernel::class]->registerCommand(new ZzFakeNoerdInstallForAgents());

    $this->artisan('noerd:install-agents')
        ->expectsOutputToContain('running "php artisan noerd:install" first')
        ->expectsConfirmation('Would you like to run php artisan migrate now?', 'no')
        ->assertSuccessful();

    expect(File::exists(config_path('noerd.php')))->toBeTrue()
        ->and(File::exists(appConfigsPath('noerd-agents/lists/ai-confirmations-list.yml')))->toBeTrue();
});

it('publishes the screens of the module without registering a tenant app', function (): void {
    zzMarkNoerdInstalled();

    $this->artisan('noerd:install-agents')
        ->expectsConfirmation('Would you like to run php artisan migrate now?', 'no')
        ->assertSuccessful();

    expect(File::exists(appConfigsPath('noerd-agents/lists/ai-confirmations-list.yml')))->toBeTrue()
        ->and(File::exists(appConfigsPath('noerd-agents/details/ai-confirmation-detail.yml')))->toBeTrue()
        ->and(File::exists(appConfigsPath('noerd-agents/navigation.yml')))->toBeFalse()
        ->and(NoerdApp::query()->where('name', 'AGENTS')->exists())->toBeFalse();
});

it('adds its setup entries and the agent field of the user screens once', function (): void {
    zzMarkNoerdInstalled();
    foreach ([
        'navigation.yml' => "blocks: []\n",
        'details/noerd-user-detail.yml' => "title: Zz\nfields:\n  - field: name\n",
        'lists/noerd-users-list.yml' => "title: Zz\ncolumns:\n  - field: name\n",
    ] as $file => $yaml) {
        File::ensureDirectoryExists(dirname(appConfigsPath("setup/{$file}")));
        File::put(appConfigsPath("setup/{$file}"), $yaml);
    }

    $this->artisan('noerd:install-agents')
        ->expectsConfirmation('Would you like to run php artisan migrate now?', 'no')
        ->assertSuccessful();
    $this->artisan('noerd:update-agents', ['--force' => true])->assertSuccessful();

    $navigation = File::get(appConfigsPath('setup/navigation.yml'));

    expect(mb_substr_count($navigation, 'route: noerd-agents.ai-runs.index'))->toBe(1)
        ->and(mb_substr_count($navigation, 'route: noerd-agents.ai-budget'))->toBe(1)
        ->and(mb_substr_count($navigation, 'route: noerd-agents.ai-agents.index'))->toBe(1)
        ->and(array_column(Yaml::parseFile(appConfigsPath('setup/details/noerd-user-detail.yml'))['fields'], 'field'))->toBe(['name', 'is_agent'])
        ->and(array_column(Yaml::parseFile(appConfigsPath('setup/lists/noerd-users-list.yml'))['columns'], 'field'))->toBe(['name', 'is_agent']);
});

it('replaces the published YAML on an update with --force', function (): void {
    zzMarkNoerdInstalled();
    $list = appConfigsPath('noerd-agents/lists/ai-confirmations-list.yml');
    File::ensureDirectoryExists(dirname($list));
    File::put($list, "title: Zz changed\n");

    $this->artisan('noerd:update-agents', ['--force' => true])->assertSuccessful();

    expect(File::get($list))->toBe(File::get(dirname(__DIR__, 2) . '/app-configs/noerd-agents/lists/ai-confirmations-list.yml'));
});
