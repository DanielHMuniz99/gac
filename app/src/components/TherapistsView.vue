<script setup lang="ts">
import ResourceView, { type ResourceConfig } from './ResourceView.vue'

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
  endpoint: '/api/therapists',
  listKey: 'therapists',
  fields: [
    { key: 'name', label: 'Nome completo', required: true, placeholder: 'Nome do profissional', autocomplete: 'off' },
    { key: 'email', label: 'E-mail', type: 'email', required: true, placeholder: 'email@exemplo.com' },
    { key: 'password', label: 'Senha inicial', type: 'password', required: true, minlength: 8, maxlength: 72, placeholder: 'Mínimo de 8 caracteres', autocomplete: 'new-password' },
  ],
  columns: [
    { key: 'name', label: 'Nome' },
    { key: 'email', label: 'E-mail' },
    { key: 'is_active', label: 'Status', format: 'status' },
  ],
  rowKey: 'uid',
  detailPath: '/terapeutas',
  fieldErrors: { email: 'Verifique o e-mail informado. Ele pode já estar cadastrado.' },
}
</script>

<template>
  <ResourceView :config="config" @session-expired="$emit('session-expired')" />
</template>
