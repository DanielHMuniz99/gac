<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { groupAppointmentsByHour } from './appointmentDayTimeline'

interface TimelineAppointment {
  uid: string
  starts_at: string
  ends_at: string
  appointment_type: 'consultation' | 'return' | 'event'
  event_title: string | null
  patient: { name: string } | null
}

const props = defineProps<{
  appointments: TimelineAppointment[]
  date: string
  selectedUid: string
}>()
const emit = defineEmits<{ select: [uid: string] }>()
const timeline = ref<HTMLElement | null>(null)
const hours = computed(() => groupAppointmentsByHour(props.appointments).map((appointments, hour) => ({
  label: `${String(hour).padStart(2, '0')}:00`,
  appointments,
})))

watch(() => [props.date, props.appointments] as const, async () => {
  await nextTick()
  const today = new Date()
  const todayKey = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`
  const firstHour = props.appointments.length
    ? Math.min(...props.appointments.map((appointment) => Number(appointment.starts_at.slice(11, 13))))
    : props.date === todayKey ? today.getHours() : 8
  const container = timeline.value
  const hour = container?.querySelector<HTMLElement>(`[data-hour="${firstHour}"]`)
  if (container && hour) container.scrollTop += hour.getBoundingClientRect().top - container.getBoundingClientRect().top
}, { immediate: true })
</script>

<template>
  <div ref="timeline" class="timeline" tabindex="0" aria-label="Linha do tempo do dia selecionado">
    <div v-for="(hour, index) in hours" :key="hour.label" class="timeline-hour" :data-hour="index">
      <span class="hour-label">{{ hour.label }}</span>
      <div class="hour-events">
        <button
          v-for="appointment in hour.appointments"
          :key="appointment.uid"
          type="button"
          class="timeline-event"
          :class="{ selected: selectedUid === appointment.uid }"
          :aria-pressed="selectedUid === appointment.uid"
          @click="emit('select', appointment.uid)"
        >
          <strong>{{ appointment.appointment_type === 'event' ? appointment.event_title || 'Evento' : appointment.patient?.name || 'Atendimento' }}</strong>
          <span>{{ appointment.starts_at.slice(11, 16) }} – {{ appointment.ends_at.slice(11, 16) }}</span>
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.timeline { max-height: 560px; overflow-y: auto; overscroll-behavior: contain; border-top: 1px solid var(--tenant-border, #e5ece6); }
.timeline:focus-visible { outline: 2px solid var(--tenant-ink, #285d43); outline-offset: -2px; }
.timeline-hour { display: grid; grid-template-columns: 45px minmax(0, 1fr); min-height: 52px; }
.hour-label { padding: 8px 6px 0 0; color: var(--tenant-muted, #718379); font-size: 11px; font-weight: 650; }
.hour-events { display: grid; align-content: start; gap: 5px; min-width: 0; padding: 6px 2px 6px 8px; border-top: 1px solid var(--tenant-border, #e5ece6); }
.timeline-hour:first-child .hour-events { border-top: 0; }
.timeline-event { display: grid; gap: 3px; width: 100%; padding: 8px 10px; border: 1px solid transparent; border-left: 3px solid var(--tenant-ink, #285d43); border-radius: 6px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); text-align: left; cursor: pointer; }
.timeline-event strong { overflow-wrap: anywhere; font-size: 12px; }
.timeline-event span { font-size: 11px; }
.timeline-event.selected, .timeline-event:hover { border-color: var(--tenant-ink, #285d43); }
.timeline-event:focus-visible { outline: 2px solid var(--tenant-ink, #285d43); outline-offset: 2px; }
</style>
