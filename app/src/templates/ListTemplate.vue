<script setup lang="ts">
// MODELO: tela de listagem. Copie este arquivo, renomeie e troque os dados/colunas.
// Para listagem + cadastro com API, prefira components/ResourceView.vue (veja TherapistsView.vue).
import { ref } from 'vue'

defineEmits<{ 'session-expired': [] }>()

const rows = ref([
  { id: 1, name: 'Item de exemplo A', email: 'a@exemplo.com', active: true },
  { id: 2, name: 'Item de exemplo B', email: 'b@exemplo.com', active: false },
])
</script>

<template>
  <div class="section-heading heading-row">
    <div>
      <span class="section-label">MODELO</span>
      <h2>Modelo de listagem<span class="heading-dot">.</span></h2>
      <p class="subtitle">Layout de referência para telas de listagem.</p>
    </div>
    <RouterLink to="/modelos/formulario" class="action-button">+ Novo registro</RouterLink>
  </div>
  <section class="content-card list-card" aria-labelledby="list-title">
    <div class="list-heading"><div><h3 id="list-title">Registros</h3><p>Descrição da lista.</p></div></div>
    <p v-if="!rows.length" class="empty-state">Nenhum registro cadastrado ainda.</p>
    <div v-else class="table-wrap">
      <table>
        <thead><tr><th>Nome</th><th>E-mail</th><th>Status</th></tr></thead>
        <tbody>
          <tr v-for="row in rows" :key="row.id">
            <td>{{ row.name }}</td>
            <td>{{ row.email }}</td>
            <td><span class="status-badge">{{ row.active ? 'Ativo' : 'Inativo' }}</span></td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
