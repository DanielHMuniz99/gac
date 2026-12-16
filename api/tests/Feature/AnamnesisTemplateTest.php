<?php

namespace Tests\Feature;

use App\Models\FormTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnamnesisTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function template(string $key, int $version, string $name, bool $active = true): void
    {
        FormTemplate::create([
            'key' => $key, 'version' => $version, 'name' => $name, 'content_hash' => hash('sha256', $key.$version),
            'schema' => ['nome' => $name, 'secoes' => [['id' => 'a'], ['id' => 'b']]], 'is_active' => $active,
        ]);
    }

    public function test_any_active_role_lists_only_latest_anamnesis_versions(): void
    {
        $this->template('anamneses/psicologia', 1, 'Antiga');
        $this->template('anamneses/psicologia', 2, 'Nova');
        $this->template('anamneses/inativa', 1, 'Inativa', false);
        $this->template('outros/algo', 1, 'Outro');

        foreach (['master', 'therapist'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => true]));
            $this->getJson('/api/anamnesis-templates')->assertOk()
                ->assertJsonCount(1, 'templates')
                ->assertJsonPath('templates.0.name', 'Nova')
                ->assertJsonPath('templates.0.version', 2)
                ->assertJsonPath('templates.0.sections', 2)
                ->assertJsonMissingPath('templates.0.schema')
                ->assertJsonMissingPath('templates.0.id');
        }
    }

    public function test_any_active_role_views_a_template_by_uid(): void
    {
        $this->template('anamneses/psicologia', 1, 'Anamnese');
        $this->template('outros/algo', 1, 'Outro');
        $this->template('anamneses/inativa', 1, 'Inativa', false);
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]));

        $uid = FormTemplate::where('key', 'anamneses/psicologia')->value('uid');
        $this->getJson("/api/anamnesis-templates/{$uid}")->assertOk()
            ->assertJsonPath('template.schema.secoes.1.id', 'b')
            ->assertJsonMissingPath('template.id');
        foreach (['outros/algo', 'anamneses/inativa'] as $key) {
            $this->getJson('/api/anamnesis-templates/'.FormTemplate::where('key', $key)->value('uid'))->assertNotFound();
        }
        $this->getJson('/api/anamnesis-templates/1')->assertNotFound();
    }

    public function test_guests_inactive_users_and_pending_password_are_blocked(): void
    {
        $this->getJson('/api/anamnesis-templates')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => false]));
        $this->getJson('/api/anamnesis-templates')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true, 'must_change_password' => true]));
        $this->getJson('/api/anamnesis-templates')->assertForbidden();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'nome' => 'Meu modelo',
            'secoes' => [[
                'titulo' => 'Dados',
                'campos' => [
                    ['label' => 'Nome', 'tipo' => 'string', 'obrigatorio' => true],
                    ['label' => 'Nome', 'tipo' => 'select', 'opcoes' => ['Sim', 'Não']],
                    ['label' => 'Detalhe', 'tipo' => 'textarea', 'condicional' => ['campo' => 'nome_2', 'valor' => 'Sim']],
                    ['label' => 'Órfão', 'tipo' => 'textarea', 'condicional' => ['campo' => 'inexistente', 'valor' => 'x']],
                ],
            ]],
        ], $overrides);
    }

    public function test_user_creates_custom_template_from_scratch_visible_only_to_owner(): void
    {
        $owner = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $this->template('anamneses/padrao', 1, 'Padrão');

        $uid = $this->actingAs($owner)->postJson('/api/anamnesis-templates', $this->payload())
            ->assertCreated()
            ->assertJsonPath('template.kind', 'custom')
            ->assertJsonPath('template.schema.secoes.0.campos.0.id', 'nome')
            ->assertJsonPath('template.schema.secoes.0.campos.1.id', 'nome_2')
            ->assertJsonPath('template.schema.secoes.0.campos.2.condicional.campo', 'nome_2')
            ->assertJsonMissingPath('template.schema.secoes.0.campos.3.condicional')
            ->json('template.uid');

        $this->getJson('/api/anamnesis-templates')->assertOk()
            ->assertJsonCount(2, 'templates')
            ->assertJsonPath('templates.0.kind', 'standard')
            ->assertJsonPath('templates.1.kind', 'custom');
        $this->getJson("/api/anamnesis-templates/{$uid}")->assertOk();

        $this->actingAs($other)->getJson('/api/anamnesis-templates')->assertJsonCount(1, 'templates')
            ->assertJsonPath('templates.0.kind', 'standard');
        $this->getJson("/api/anamnesis-templates/{$uid}")->assertNotFound();
    }

    public function test_copy_from_standard_keeps_standard_untouched_and_links_source(): void
    {
        $this->template('anamneses/padrao', 1, 'Padrão');
        $standard = FormTemplate::where('key', 'anamneses/padrao')->firstOrFail();
        $before = $standard->fresh()->toArray();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]));

        $uid = $this->postJson('/api/anamnesis-templates', $this->payload(['source_uid' => $standard->uid]))
            ->assertCreated()->json('template.uid');

        $copy = FormTemplate::where('uid', $uid)->firstOrFail();
        $this->assertSame($standard->id, $copy->source_template_id);
        $this->assertNotNull($copy->owner_id);
        $this->assertSame($before, $standard->fresh()->toArray());
        $this->assertNull($standard->fresh()->owner_id);
    }

    public function test_creation_validates_structure(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]));

        $this->postJson('/api/anamnesis-templates', [])->assertUnprocessable()->assertJsonValidationErrors(['nome', 'secoes']);
        $this->postJson('/api/anamnesis-templates', $this->payload(['secoes' => [['titulo' => 'A', 'campos' => [['label' => 'X', 'tipo' => 'bogus']]]]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['secoes.0.campos.0.tipo']);
        $this->postJson('/api/anamnesis-templates', $this->payload(['secoes' => [['titulo' => 'A', 'campos' => [['label' => 'X', 'tipo' => 'select']]]]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['secoes.0.campos.0.opcoes']);
        $this->postJson('/api/anamnesis-templates', $this->payload(['secoes' => [['titulo' => 'A', 'campos' => [['label' => 'X', 'tipo' => 'scale', 'min' => 5, 'max' => 3]]]]]))
            ->assertUnprocessable();
        $this->assertSame(0, FormTemplate::count());
    }

    public function test_guests_cannot_create_templates(): void
    {
        $this->postJson('/api/anamnesis-templates', $this->payload())->assertUnauthorized();
    }
}
