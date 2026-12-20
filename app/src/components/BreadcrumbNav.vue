<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'

const route = useRoute()
const router = useRouter()

function segmentLabel(segment: string) {
  try {
    return decodeURIComponent(segment).replace(/[-_]+/g, ' ')
  } catch (error) {
    if (!(error instanceof URIError)) throw error
    console.warn('Não foi possível decodificar um segmento do caminho de navegação.', error)
    return segment.replace(/[-_]+/g, ' ')
  }
}

const breadcrumbs = computed(() => {
  const segments = route.path.split('/').filter(Boolean)
  const items = [{ label: 'Início', path: '/' }]

  segments.forEach((segment, index) => {
    const path = `/${segments.slice(0, index + 1).join('/')}`
    const resolved = router.resolve(path)
    const record = resolved.matched.at(-1)
    const isPage = !!record && !record.redirect
    const isParameter = isPage && record.path.split('/').at(-1)?.startsWith(':')
    const configuredLabel = isPage && typeof record.meta.breadcrumb === 'string' ? record.meta.breadcrumb : ''
    const label = configuredLabel || (isParameter ? 'Detalhes' : segmentLabel(segment))

    items.push({ label: label.charAt(0).toLocaleUpperCase('pt-BR') + label.slice(1), path: isPage ? path : '' })
  })

  return items
})
</script>

<template>
  <nav class="breadcrumbs" aria-label="Caminho de navegação">
    <ol>
      <li v-for="(item, index) in breadcrumbs" :key="index">
        <span v-if="index > 0" class="separator" aria-hidden="true">/</span>
        <span v-if="index === breadcrumbs.length - 1" aria-current="page">{{ item.label }}</span>
        <RouterLink v-else-if="item.path" :to="item.path">{{ item.label }}</RouterLink>
        <span v-else>{{ item.label }}</span>
      </li>
    </ol>
  </nav>
</template>

<style scoped>
.breadcrumbs { margin-bottom: 24px; color: var(--tenant-muted, #718379); font-size: 11px; font-weight: 700; letter-spacing: 1px; }
.breadcrumbs ol { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 0; margin: 0; list-style: none; }
.breadcrumbs li { display: flex; align-items: center; gap: 8px; min-width: 0; overflow-wrap: anywhere; }
.breadcrumbs a { color: inherit; text-decoration: none; }
.breadcrumbs a:hover { text-decoration: underline; }
.breadcrumbs a:focus-visible { outline: 2px solid var(--tenant-ink, #285d43); outline-offset: 3px; border-radius: 2px; }
.breadcrumbs [aria-current="page"] { color: var(--tenant-ink, #285d43); }
.separator { color: var(--tenant-muted, #a4b1a7); }
</style>
