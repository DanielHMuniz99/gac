<?php

namespace App\Http\Controllers;

use App\Models\FormTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AnamnesisTemplateController extends Controller
{
    private const TYPES = ['string', 'textarea', 'number', 'date', 'select', 'scale'];

    public function index(Request $request): JsonResponse
    {
        $templates = FormTemplate::visibleTo($request->user())
            ->orderByDesc('version')
            ->get()
            ->unique('key')
            ->sortBy(fn (FormTemplate $template) => [$template->owner_id === null ? 0 : 1, mb_strtolower($template->name)])
            ->values();

        return response()->json([
            'templates' => $templates->map(fn (FormTemplate $template) => [
                'uid' => $template->uid,
                'name' => $template->name,
                'specialty' => $template->specialty,
                'description' => $template->schema['descricao'] ?? null,
                'kind' => $template->owner_id === null ? 'standard' : 'custom',
                'version' => $template->version,
                'sections' => count($template->schema['secoes'] ?? []),
                'updated_at' => $template->updated_at,
            ]),
        ]);
    }

    public function show(Request $request, string $uid): JsonResponse
    {
        $template = FormTemplate::visibleTo($request->user())->where('uid', $uid)->firstOrFail();

        return response()->json(['template' => $this->detail($template)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'especialidade' => ['nullable', 'string', 'max:255'],
            'descricao' => ['nullable', 'string', 'max:1000'],
            'source_uid' => ['nullable', 'string', 'regex:/^[0-9a-f]{32}$/'],
            'secoes' => ['required', 'array', 'min:1', 'max:50'],
            'secoes.*.titulo' => ['required', 'string', 'max:255'],
            'secoes.*.campos' => ['required', 'array', 'min:1', 'max:100'],
            'secoes.*.campos.*.id' => ['nullable', 'string', 'regex:/^[a-z0-9_]{1,60}$/'],
            'secoes.*.campos.*.label' => ['required', 'string', 'max:500'],
            'secoes.*.campos.*.tipo' => ['required', Rule::in(self::TYPES)],
            'secoes.*.campos.*.obrigatorio' => ['nullable', 'boolean'],
            'secoes.*.campos.*.placeholder' => ['nullable', 'string', 'max:255'],
            'secoes.*.campos.*.opcoes' => ['nullable', 'array', 'max:50'],
            'secoes.*.campos.*.opcoes.*' => ['required', 'string', 'max:255'],
            'secoes.*.campos.*.min' => ['nullable', 'integer', 'between:0,100'],
            'secoes.*.campos.*.max' => ['nullable', 'integer', 'between:1,100'],
            'secoes.*.campos.*.condicional' => ['nullable', 'array'],
            'secoes.*.campos.*.condicional.campo' => ['required_with:secoes.*.campos.*.condicional', 'string', 'max:60'],
            'secoes.*.campos.*.condicional.valor' => ['required_with:secoes.*.campos.*.condicional', 'string', 'max:255'],
        ]);

        foreach ($data['secoes'] as $s => $section) {
            foreach ($section['campos'] as $f => $field) {
                if ($field['tipo'] === 'select' && empty($field['opcoes'])) {
                    return response()->json([
                        'message' => 'Campos de seleção precisam de opções.',
                        'errors' => ["secoes.$s.campos.$f.opcoes" => ['Informe ao menos uma opção.']],
                    ], 422);
                }
                if ($field['tipo'] === 'scale' && ($field['min'] ?? 0) >= ($field['max'] ?? 10)) {
                    return response()->json([
                        'message' => 'O valor mínimo da escala deve ser menor que o máximo.',
                        'errors' => ["secoes.$s.campos.$f.min" => ['Mínimo inválido.']],
                    ], 422);
                }
            }
        }

        $source = isset($data['source_uid'])
            ? FormTemplate::visibleTo($request->user())->where('uid', $data['source_uid'])->first()
            : null;

        $template = FormTemplate::create([
            'key' => 'custom/'.bin2hex(random_bytes(16)),
            'version' => 1,
            'name' => $data['nome'],
            'specialty' => $data['especialidade'] ?? null,
            'source_version' => '1.0',
            'content_hash' => '',
            'schema' => $schema = $this->buildSchema($data),
            'owner_id' => $request->user()->id,
            'source_template_id' => $source?->id,
        ]);
        $template->update(['content_hash' => hash('sha256', json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))]);

        return response()->json(['template' => $this->detail($template)], 201);
    }

    private function detail(FormTemplate $template): array
    {
        return [
            'uid' => $template->uid,
            'name' => $template->name,
            'specialty' => $template->specialty,
            'kind' => $template->owner_id === null ? 'standard' : 'custom',
            'version' => $template->version,
            'schema' => $template->schema,
        ];
    }

    /** Monta o schema no mesmo formato dos modelos importados, com ids únicos e condições válidas. */
    private function buildSchema(array $data): array
    {
        $usedFieldIds = [];
        $usedSectionIds = [];
        $sections = [];

        foreach ($data['secoes'] as $section) {
            $fields = [];
            foreach ($section['campos'] as $field) {
                $id = $this->uniqueId($field['id'] ?? Str::slug($field['label'], '_'), 'campo', $usedFieldIds);
                $item = [
                    'id' => $id,
                    'label' => trim($field['label']),
                    'tipo' => $field['tipo'],
                    'obrigatorio' => (bool) ($field['obrigatorio'] ?? false),
                ];
                if (filled($field['placeholder'] ?? null)) {
                    $item['placeholder'] = $field['placeholder'];
                }
                if ($field['tipo'] === 'select') {
                    $item['opcoes'] = array_values(array_unique(array_map('trim', $field['opcoes'])));
                }
                if ($field['tipo'] === 'scale') {
                    $item['min'] = $field['min'] ?? 0;
                    $item['max'] = $field['max'] ?? 10;
                }
                if (! empty($field['condicional'])) {
                    $item['condicional'] = $field['condicional'];
                }
                $fields[] = $item;
            }
            $sections[] = [
                'id' => $this->uniqueId(Str::slug($section['titulo'], '_'), 'secao', $usedSectionIds),
                'titulo' => trim($section['titulo']),
                'campos' => $fields,
            ];
        }

        foreach ($sections as &$section) {
            foreach ($section['campos'] as &$field) {
                if (isset($field['condicional']) && ! in_array($field['condicional']['campo'], $usedFieldIds, true)) {
                    unset($field['condicional']);
                }
            }
        }
        unset($section, $field);

        return array_filter([
            'nome' => trim($data['nome']),
            'especialidade' => $data['especialidade'] ?? null,
            'versao' => '1.0',
            'descricao' => $data['descricao'] ?? null,
            'secoes' => $sections,
        ], fn ($value) => $value !== null && $value !== '');
    }

    private function uniqueId(string $base, string $fallback, array &$used): string
    {
        $base = substr($base !== '' ? $base : $fallback, 0, 50);
        $id = $base;
        for ($n = 2; in_array($id, $used, true); $n++) {
            $id = "{$base}_{$n}";
        }
        $used[] = $id;

        return $id;
    }
}
