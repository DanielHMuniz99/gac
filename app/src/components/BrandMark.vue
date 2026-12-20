<script setup lang="ts">
import { inject } from 'vue'
import { appearanceKey } from '../appearance'

const appearance = inject(appearanceKey)
</script>

<template>
  <img v-if="appearance?.logo_url" class="brand-logo" :src="appearance.logo_url" alt="" />
  <span v-else class="brand-mark" aria-hidden="true">✳</span>
</template>
