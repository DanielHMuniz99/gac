<script setup lang="ts">
import type { User } from '../api'

defineProps<{ user: User; busy: boolean }>()
defineEmits<{ logout: [] }>()
</script>

<template>
  <aside class="sidebar">
    <div class="sidebar-brand"><span class="brand-mark" aria-hidden="true">✳</span> GACC<span class="brand-dot">.</span></div>
    <nav aria-label="Menu principal">
      <span class="nav-label">PRINCIPAL</span>
      <RouterLink to="/" class="nav-item" exact-active-class="active"><span aria-hidden="true">▦</span> Visão geral</RouterLink>
      <RouterLink to="/consultorio" class="nav-item" active-class="active"><span aria-hidden="true">◷</span> Consultório</RouterLink>
      <RouterLink v-if="user.role === 'master'" to="/terapeutas" class="nav-item" active-class="active"><span aria-hidden="true">♧</span> Terapeutas</RouterLink>
      <RouterLink v-if="user.role === 'master'" to="/pacientes" class="nav-item" active-class="active"><span aria-hidden="true">☺</span> Pacientes</RouterLink>
      <RouterLink to="/modelos-anamnese" class="nav-item" active-class="active"><span aria-hidden="true">☰</span> Modelos de anamnese</RouterLink>
    </nav>
    <div class="sidebar-bottom">
      <div class="sidebar-user"><span class="avatar">{{ user.name.charAt(0).toUpperCase() }}</span><div><strong>{{ user.name }}</strong><small>{{ user.role === 'master' ? 'Administrador' : 'Terapeuta' }}</small></div></div>
      <button class="logout-button" type="button" :disabled="busy" @click="$emit('logout')">{{ busy ? 'Saindo...' : 'Sair da conta' }} <span aria-hidden="true">↗</span></button>
    </div>
  </aside>
</template>
