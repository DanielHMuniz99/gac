<script setup lang="ts">
import ResourceView, { type ResourceConfig } from '../ResourceView.vue'

defineEmits<{ 'session-expired': [] }>()

const today = new Date().toISOString().slice(0, 10)

const config: ResourceConfig = {
  eyebrow: 'ATENDIMENTO',
  title: 'Pacientes',
  subtitle: 'Gerencie os pacientes acompanhados neste ambiente.',
  newLabel: '+ Novo paciente',
  formTitle: 'Novo paciente',
  formSubtitle: 'Preencha os dados para cadastrar o paciente.',
  submitLabel: 'Cadastrar paciente',
  listTitle: 'Pacientes cadastrados',
  listSubtitle: 'Pessoas acompanhadas neste ambiente.',
  emptyMessage: 'Nenhum paciente cadastrado ainda.',
  successMessage: 'Paciente cadastrado com sucesso.',
  createPath: '/pacientes/novo',
  listPath: '/pacientes',
  detailPath: '/pacientes',
  detailTitle: 'Detalhes e reativação',
  detailIcon: '↗',
  endpoint: '/api/patients',
  listKey: 'patients',
  rowKey: 'uid',
  fields: [
    { key: 'name', label: 'Nome completo', required: true, placeholder: 'Nome do paciente' },
    { key: 'birth_date', label: 'Data de nascimento', type: 'date', required: true },
    { key: 'guardian_name', label: 'Responsável', placeholder: 'Nome do responsável' },
    { key: 'phone', label: 'Telefone', type: 'tel', maxlength: 30, placeholder: '(00) 00000-0000' },
    { key: 'email', label: 'E-mail', type: 'email', placeholder: 'email@exemplo.com' },
  ],
  columns: [
    { key: 'name', label: 'Nome' },
    { key: 'birth_date', label: 'Nascimento', format: 'date' },
    { key: 'guardian_name', label: 'Responsável' },
    { key: 'phone', label: 'Telefone' },
    { key: 'is_active', label: 'Status', format: 'status' },
  ],
  fieldErrors: {
    birth_date: `Informe uma data de nascimento válida, entre 1900 e ${today.split('-').reverse().join('/')}.`,
    email: 'Informe um e-mail válido.',
  },
}
</script>

<template>
  <div class="patients-view">
    <ResourceView :config="config" @session-expired="$emit('session-expired')" />
  </div>
</template>

<style scoped>
.patients-view :deep(.form-card form) { max-width: none; }
</style>
