<script setup lang="ts">
import ResourceView, { type ResourceConfig } from '../ResourceView.vue'

defineEmits<{ 'session-expired': [] }>()

const config: ResourceConfig = {
  eyebrow: 'ANAMNESE',
  title: 'Modelos de anamnese',
  subtitle: 'Modelos padrão e os modelos criados por você.',
  newLabel: '+ Novo modelo',
  formTitle: '',
  formSubtitle: '',
  submitLabel: '',
  listTitle: 'Modelos disponíveis',
  listSubtitle: 'Modelos padrão ficam disponíveis para todos; os personalizados só para quem os criou.',
  emptyMessage: 'Nenhum modelo de anamnese disponível.',
  successMessage: '',
  endpoint: '/api/anamnesis-templates',
  listKey: 'templates',
  readonly: true,
  createPath: '/modelos-anamnese/novo',
  rowKey: 'uid',
  actions: [
    { icon: '👁', title: 'Visualizar modelo', to: (row) => `/modelos-anamnese/${row.uid}` },
    { icon: '⧉', title: 'Criar novo modelo a partir deste', to: (row) => `/modelos-anamnese/novo?base=${row.uid}` },
  ],
  fields: [],
  columns: [
    { key: 'name', label: 'Modelo' },
    { key: 'kind', label: 'Tipo', map: { standard: 'Padrão', custom: 'Meu modelo' } },
    { key: 'specialty', label: 'Especialidade' },
    { key: 'description', label: 'Descrição' },
    { key: 'sections', label: 'Seções' },
    { key: 'version', label: 'Versão' },
  ],
}
</script>

<template>
  <ResourceView :config="config" @session-expired="$emit('session-expired')" />
</template>
