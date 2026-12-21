<script setup lang="ts">
import type { User } from '../../api'
import BrandMark from '../BrandMark.vue'

defineProps<{ tenantName: string; user: User; busy: boolean }>()
defineEmits<{ logout: [] }>()
</script>

<template>
  <aside class="sidebar">
    <div class="sidebar-brand"><BrandMark /><span>{{ tenantName }}<span class="brand-dot">.</span></span></div>
    <nav aria-label="Menu principal">
      <span class="nav-label">PRINCIPAL</span>
      <RouterLink to="/" class="nav-item" exact-active-class="active"><span aria-hidden="true">▦</span> Visão geral</RouterLink>
      <RouterLink to="/consultorio" class="nav-item" active-class="active"><span aria-hidden="true">◷</span> Consultório</RouterLink>
      <RouterLink to="/agendamentos" class="nav-item" active-class="active"><span aria-hidden="true">▤</span> Agendamentos</RouterLink>
      <RouterLink v-if="user.role === 'master'" to="/terapeutas" class="nav-item" active-class="active"><span aria-hidden="true">♧</span> Terapeutas</RouterLink>
      <RouterLink v-if="user.role === 'master'" to="/pacientes" class="nav-item" active-class="active"><span aria-hidden="true">☺</span> Pacientes</RouterLink>
      <RouterLink v-if="user.role === 'master'" to="/convenios" class="nav-item" active-class="active"><span aria-hidden="true">▣</span> Convênios</RouterLink>
      <RouterLink v-if="user.role === 'master'" to="/servicos" class="nav-item" active-class="active"><span aria-hidden="true">◉</span> Serviços</RouterLink>
      <RouterLink v-if="user.role === 'master'" to="/salas" class="nav-item" active-class="active"><span aria-hidden="true">▱</span> Salas</RouterLink>
      <RouterLink to="/modelos-anamnese" class="nav-item" active-class="active"><span aria-hidden="true">☰</span> Modelos de anamnese</RouterLink>
      <RouterLink v-if="user.role === 'master'" to="/configuracoes" class="nav-item" active-class="active"><span aria-hidden="true">⚙</span> Configurações</RouterLink>
    </nav>
    <div class="sidebar-bottom">
      <div class="sidebar-user"><span class="avatar">{{ user.name.charAt(0).toUpperCase() }}</span><div><strong>{{ user.name }}</strong><small>{{ user.role === 'master' ? 'Administrador' : 'Terapeuta' }}</small></div></div>
      <button class="logout-button" type="button" :disabled="busy" @click="$emit('logout')">{{ busy ? 'Saindo...' : 'Sair da conta' }} <span aria-hidden="true">↗</span></button>
    </div>
  </aside>
</template>
