<template>
  <div class="ot-about">
    <AppFacts :facts="facts" />

    <AppEmpty
      v-if="!view.maintenance.length"
      icon="bi bi-tools"
      :text="t(`${KEY}.noneText`)"
      :title="t(`${KEY}.none`)"
    />
    <div v-else class="ot-list">
      <component
        :is="can.maintenance.value ? RouterLink : 'div'"
        v-for="(log, index) in view.maintenance"
        :key="log.id"
        class="ot-row"
        :class="{ 'is-link': can.maintenance.value }"
        :style="{ '--i': index }"
        :to="
          can.maintenance.value
            ? { name: 'maintenance-management', query: { report: log.id } }
            : undefined
        "
      >
        <span
          class="ot-row__mark"
          :style="{ '--ot-mark': log.in_effect ? 'var(--ot-warning)' : undefined }"
          aria-hidden="true"
        >
          <i class="bi bi-tools"></i>
        </span>
        <span class="ot-row__body">
          <span class="ot-row__title">{{ log.title }}</span>
          <span class="ot-row__meta">
            <span dir="ltr">{{ log.reference }}</span> · {{ when(log) }}
          </span>
        </span>
        <span class="ot-row__end">
          <span class="ot-badge" :class="log.in_effect ? 'is-warning' : 'is-plain'">
            {{ t(`${KEY}.${log.in_effect ? 'inEffect' : 'open'}`) }}
          </span>
        </span>
      </component>
    </div>

    <div v-if="can.report.value || can.equipment.value" class="ot-about__more">
      <AppButton
        v-if="can.report.value"
        icon="bi bi-exclamation-triangle"
        tag="RouterLink"
        :to="{ name: 'maintenance-management', query: { new: 'room', target: view.id } }"
        variant="quiet"
      >
        {{ t(`${KEY}.report`) }}
      </AppButton>
      <AppButton
        v-if="can.equipment.value"
        icon="bi bi-pc-display"
        tag="RouterLink"
        :to="{ name: 'equipment-management', query: { side: 'units', room: view.id } }"
        variant="quiet"
      >
        {{ t(`${KEY}.toEquipment`) }}
      </AppButton>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import AppFacts from '@/components/common/AppFacts.vue'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { sayDate } from '@/lib/formats'
import { useCounted } from '@/lib/useCounted'

/**
 * A room's upkeep: the equipment kept in it, and its maintenance reports
 * still in hand, the one keeping it out of use first, each opening on the
 * maintenance page; a fault in it is reported from here.
 */
const KEY = 'pages.roomsManagement.details.upkeep'

const props = defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const counted = useCounted()
const { can } = usePlaces()

const facts = computed(() => [
  {
    label: t(`${KEY}.equipment`),
    value: counted('pages.roomsManagement.equipment', props.view.equipment, { zero: true }),
  },
])

/** Until when it is expected to keep the room, or since when. */
const when = (log) =>
  log.expected_until
    ? t(`${KEY}.until`, { date: sayDate(log.expected_until) })
    : log.starts_at
      ? t(`${KEY}.since`, { date: sayDate(log.starts_at) })
      : t(`${KEY}.noDate`)
</script>
