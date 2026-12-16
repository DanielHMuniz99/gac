<script setup lang="ts">
// MODELO: tela de formulário. Copie este arquivo, renomeie e troque os campos/endpoint.
import { ref } from 'vue'
import { useRouter } from 'vue-router'

defineEmits<{ 'session-expired': [] }>()

const router = useRouter()
const form = ref({ name: '', email: '', notes: '' })
const saving = ref(false)

async function submit() {
  saving.value = true
  // Troque por request()/getCsrfToken() de ../api ao ligar na API real.
  await router.push('/modelos/lista')
  saving.value = false
}
</script>

<template>
  <div class="section-heading">
    <span class="section-label">MODELO</span>
    <h2>Modelo de formulário<span class="heading-dot">.</span></h2>
    <p class="subtitle">Layout de referência para telas de cadastro.</p>
  </div>
  <section class="content-card form-card">
    <h3>Novo registro</h3>
    <p>Preencha os dados abaixo.</p>
    <form @submit.prevent="submit">
      <label for="tpl-name">Nome</label>
      <input id="tpl-name" v-model="form.name" required maxlength="255" autocomplete="off" />
      <label for="tpl-email">E-mail</label>
      <input id="tpl-email" v-model="form.email" type="email" required maxlength="255" autocomplete="off" />
      <label for="tpl-notes">Observações<span class="optional"> (opcional)</span></label>
      <input id="tpl-notes" v-model="form.notes" maxlength="255" autocomplete="off" />
      <div class="form-actions">
        <RouterLink to="/modelos/lista" class="secondary-button">Cancelar</RouterLink>
        <button type="submit" class="action-button" :disabled="saving">{{ saving ? 'Salvando...' : 'Salvar' }}</button>
      </div>
    </form>
  </section>
</template>
