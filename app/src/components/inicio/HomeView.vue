<script setup lang="ts">
import type { User } from '../../api'
defineProps<{ user: User }>()
defineEmits<{ 'session-expired': [] }>()
</script>

<template>
  <div class="section-heading">
    <span class="section-label">VISÃO GERAL</span>
    <h2>Olá, {{ user.name }}<span class="heading-dot">.</span></h2>
    <p class="subtitle">Boas-vindas ao seu espaço de cuidado.</p>
  </div>
  <div class="welcome-card">
    <span class="welcome-icon" aria-hidden="true">✳</span>
    <div><h3>Um bom dia começa aqui</h3><p>Este é o início da sua jornada na plataforma. Mais funcionalidades estarão disponíveis em breve.</p>
      <RouterLink v-if="user.role === 'master'" to="/terapeutas" class="text-button">Gerenciar terapeutas <span aria-hidden="true">→</span></RouterLink>
    </div>
  </div>
</template>
