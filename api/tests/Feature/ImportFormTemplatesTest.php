<?php

namespace Tests\Feature;

use App\Models\FormTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ImportFormTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/form-templates');
        File::deleteDirectory($this->dir);
        File::makeDirectory($this->dir.'/anamneses', 0755, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function write(string $name, array $data): void
    {
        File::put("{$this->dir}/{$name}.json", json_encode($data));
    }

    public function test_import_is_idempotent_and_versions_changed_content(): void
    {
        $this->write('anamneses/psicologia', ['nome' => 'Anamnese', 'versao' => '1.0', 'secoes' => [['id' => 'a']]]);

        $this->artisan('form-templates:import', ['--path' => $this->dir])->assertSuccessful();
        $this->artisan('form-templates:import', ['--path' => $this->dir])->assertSuccessful();
        $this->assertSame(1, FormTemplate::count());

        $this->write('anamneses/psicologia', ['nome' => 'Anamnese', 'versao' => '1.1', 'secoes' => [['id' => 'b']]]);
        $this->artisan('form-templates:import', ['--path' => $this->dir])->assertSuccessful();

        $this->assertSame([1, 2], FormTemplate::orderBy('version')->pluck('version')->all());
        $latest = FormTemplate::where('version', 2)->firstOrFail();
        $this->assertSame('anamneses/psicologia', $latest->key);
        $this->assertSame('b', $latest->schema['secoes'][0]['id']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $latest->uid);
    }

    public function test_invalid_json_fails_without_saving(): void
    {
        $this->write('anamneses/ruim', ['nome' => 'Sem seções']);

        $this->artisan('form-templates:import', ['--path' => $this->dir])->assertFailed();
        $this->assertSame(0, FormTemplate::count());
    }
}
