<script setup lang="ts">
import ResourceView, { type ResourceConfig } from '../ResourceView.vue'

defineEmits<{ 'session-expired': [] }>()

const config: ResourceConfig = {
  eyebrow: 'CADASTROS',
  title: 'Serviços',
  subtitle: 'Gerencie os serviços oferecidos nos atendimentos.',
  newLabel: '+ Novo serviço',
  formTitle: 'Novo serviço',
  formSubtitle: 'Informe o nome e a duração. O preço é opcional.',
  submitLabel: 'Cadastrar serviço',
  listTitle: 'Serviços cadastrados',
  listSubtitle: 'Serviços disponíveis neste ambiente.',
  emptyMessage: 'Nenhum serviço cadastrado ainda.',
  successMessage: 'Serviço cadastrado com sucesso.',
  createPath: '/servicos/novo',
  listPath: '/servicos',
  endpoint: '/api/services',
  listKey: 'services',
  rowKey: 'uid',
  fields: [
    { key: 'name', label: 'Nome do serviço', required: true, placeholder: 'Ex.: Atendimento clínico' },
    { key: 'duration_minutes', label: 'Duração (minutos)', type: 'number', required: true, min: 1, step: '1', placeholder: '50' },
    { key: 'price', label: 'Preço', type: 'number', min: 0, step: '0.01', placeholder: '0,00' },
  ],
  columns: [
    { key: 'name', label: 'Serviço' },
    { key: 'duration_minutes', label: 'Duração', format: 'duration' },
    { key: 'price', label: 'Preço', format: 'currency' },
    { key: 'is_active', label: 'Status', format: 'status' },
  ],
  fieldErrors: {
    name: 'Informe um nome válido e verifique se já não existe um serviço com esse nome.',
    duration_minutes: 'Informe a duração do serviço em minutos (de 1 a 1440).',
    price: 'Informe um preço válido, igual ou maior que zero.',
  },
}
</script>

<template>
  <div class="services-view">
    <ResourceView :config="config" @session-expired="$emit('session-expired')" />
  </div>
</template>

<style scoped>
.services-view :deep(.form-card form) { max-width: none; }
</style>
