<script setup lang="ts">
import ResourceView, { type ResourceConfig } from '../ResourceView.vue'

const props = defineProps<{ tenantName: string }>()
defineEmits<{ 'session-expired': [] }>()

const config: ResourceConfig = {
  eyebrow: 'EQUIPE',
  title: 'Terapeutas',
  subtitle: 'Gerencie os profissionais com acesso à plataforma.',
  newLabel: '+ Novo terapeuta',
  formTitle: 'Novo terapeuta',
  formSubtitle: 'Preencha os dados para criar o acesso. O terapeuta definirá uma nova senha no primeiro acesso.',
  submitLabel: 'Cadastrar terapeuta',
  listTitle: 'Equipe cadastrada',
  listSubtitle: 'Profissionais com acesso a este ambiente.',
  emptyMessage: 'Nenhum terapeuta cadastrado ainda.',
  successMessage: 'Terapeuta cadastrado com sucesso.',
  createPath: '/terapeutas/novo',
  listPath: '/terapeutas',
  endpoint: '/api/therapists',
  listKey: 'therapists',
  rowKey: 'uid',
  sections: [
    { key: 'identification', title: 'Identificação' },
    { key: 'login', title: 'Dados de login' },
  ],
  detailPath: '/terapeutas',
  fields: [
    { key: 'name', label: 'Nome completo', required: true, placeholder: 'Nome do profissional', autocomplete: 'name', section: 'identification' },
    { key: 'cpf', label: 'CPF', required: true, maxlength: 14, placeholder: '000.000.000-00', section: 'identification' },
    { key: 'cellphone', label: 'Celular', type: 'tel', required: true, maxlength: 15, placeholder: '(00) 00000-0000', section: 'identification' },
    { key: 'birth_date', label: 'Data de nascimento', type: 'date', required: true, section: 'identification' },
    { key: 'company', label: 'Empresa', type: 'select', required: true, disabled: true, submit: false, defaultValue: props.tenantName, options: [
      { value: props.tenantName, label: props.tenantName },
    ], section: 'identification' },
    { key: 'email', label: 'E-mail', type: 'email', required: true, placeholder: 'dev@logossystem.com.br', autocomplete: 'email', section: 'login' },
    { key: 'password', label: 'Senha inicial', type: 'password', required: true, minlength: 8, maxlength: 72, placeholder: 'Mínimo de 8 caracteres', autocomplete: 'new-password', section: 'login' },
    { key: 'role', label: 'Tipo de acesso', type: 'select', required: true, placeholder: 'Selecione', options: [
      { value: 'therapist', label: 'Colaborador' },
      { value: 'master', label: 'Administrador' },
    ], section: 'login' },
  ],
  fieldErrors: {
    name: 'Informe o nome completo.',
    cpf: 'Informe um CPF válido que ainda não esteja cadastrado.',
    cellphone: 'Informe um celular com DDD.',
    birth_date: 'Informe uma data de nascimento válida.',
    email: 'Verifique o e-mail informado. Ele pode já estar cadastrado.',
    password: 'A senha inicial precisa ter de 8 a 72 caracteres.',
  },
  columns: [
    { key: 'name', label: 'Nome' },
    { key: 'cpf', label: 'CPF' },
    { key: 'cellphone', label: 'Celular' },
    { key: 'email', label: 'E-mail' },
    { key: 'role', label: 'Tipo de acesso', map: { therapist: 'Colaborador', master: 'Administrador' } },
    { key: 'is_active', label: 'Status', format: 'status' },
  ],
}
</script>

<template>
  <div class="therapists-view">
    <ResourceView :config="config" @session-expired="$emit('session-expired')" />
  </div>
</template>

<style scoped>
.therapists-view :deep(.form-card form) { max-width: none; }
</style>
