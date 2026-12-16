<?php

namespace App\Console\Commands;

use App\Models\FormTemplate;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

#[Signature('form-templates:import {--path= : Pasta com os JSON (padrão: resources/form-templates)}')]
#[Description('Importa os modelos JSON de resources/form-templates para o banco, criando nova versão quando o conteúdo mudar')]
class ImportFormTemplates extends Command
{
    public function handle(): int
    {
        $base = rtrim($this->option('path') ?: resource_path('form-templates'), '/');
        if (! File::isDirectory($base)) {
            $this->error("Pasta não encontrada: {$base}");

            return self::FAILURE;
        }

        $failed = false;
        foreach (File::allFiles($base) as $file) {
            if ($file->getExtension() !== 'json') {
                continue;
            }

            $key = preg_replace('/\.json$/', '', $file->getRelativePathname());
            $data = json_decode($file->getContents(), true);

            if (! is_array($data) || ! is_string($data['nome'] ?? null) || ! is_array($data['secoes'] ?? null)) {
                $this->error("{$key}: JSON inválido (esperado 'nome' e 'secoes').");
                $failed = true;

                continue;
            }

            $hash = hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            DB::transaction(function () use ($key, $data, $hash): void {
                $latest = FormTemplate::where('key', $key)->orderByDesc('version')->lockForUpdate()->first();

                if ($latest?->content_hash === $hash) {
                    $this->line("{$key}: sem mudanças (v{$latest->version}).");

                    return;
                }

                $version = ($latest?->version ?? 0) + 1;
                FormTemplate::create([
                    'key' => $key,
                    'version' => $version,
                    'name' => $data['nome'],
                    'specialty' => $data['especialidade'] ?? null,
                    'source_version' => isset($data['versao']) ? (string) $data['versao'] : null,
                    'content_hash' => $hash,
                    'schema' => $data,
                ]);
                $this->info("{$key}: importado como v{$version}.");
            });
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
