<script setup lang="ts">
import ResourceView, { type ResourceConfig } from '../ResourceView.vue'

defineEmits<{ 'session-expired': [] }>()

const config: ResourceConfig = {
  eyebrow: 'CADASTROS',
  title: 'Convênios',
  subtitle: 'Gerencie os convênios disponíveis para os atendimentos.',
  newLabel: '+ Novo convênio',
  formTitle: 'Novo convênio',
  formSubtitle: 'Informe o nome e, se necessário, uma descrição.',
  submitLabel: 'Cadastrar convênio',
  listTitle: 'Convênios cadastrados',
  listSubtitle: 'Convênios disponíveis neste ambiente.',
  emptyMessage: 'Nenhum convênio cadastrado ainda.',
  successMessage: 'Convênio cadastrado com sucesso.',
  createPath: '/convenios/novo',
  listPath: '/convenios',
  endpoint: '/api/insurances',
  listKey: 'insurances',
  rowKey: 'uid',
  fields: [
    { key: 'name', label: 'Nome do convênio', required: true, placeholder: 'Ex.: Convênio Exemplo' },
    { key: 'description', label: 'Descrição', maxlength: 1000, placeholder: 'Informações adicionais (opcional)' },
  ],
  columns: [
    { key: 'name', label: 'Nome' },
    { key: 'description', label: 'Descrição' },
    { key: 'is_active', label: 'Status', format: 'status' },
  ],
  fieldErrors: { name: 'Informe um nome válido e verifique se já não existe um convênio com esse nome.' },
}
</script>

<template>
  <div class="insurances-view">
    <ResourceView :config="config" @session-expired="$emit('session-expired')" />
  </div>
</template>

<style scoped>
.insurances-view :deep(.form-card form) { max-width: none; }
</style>
