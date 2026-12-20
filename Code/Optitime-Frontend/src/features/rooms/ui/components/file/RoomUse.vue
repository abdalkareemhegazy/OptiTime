<template>
  <div class="ot-form">
    <!-- Whether it is in service -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.service`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.serviceHint`) }}</p>
      </header>
      <AppChoiceCards
        :across="3"
        :label="t(`${KEY}.status`)"
        :model-value="editor.draft.status"
        :options="statuses"
        @update:model-value="editor.setField('status', $event)"
      />
    </section>

    <!-- What it is used for -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.use`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.useHint`) }}</p>
      </header>
      <label v-for="flag in FLAGS" :key="flag" class="ot-switch">
        <AppToggleSwitch
          :model-value="editor.draft[flag]"
          @update:model-value="editor.setField(flag, $event)"
        />
        <span>
          <b>{{ t(`${KEY}.flags.${flag}`) }}</b>
          <small>{{ t(`${KEY}.flagHints.${flag}`) }}</small>
        </span>
      </label>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppChoiceCards from '@/components/common/AppChoiceCards.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import { ROOM_STATUSES } from '@/features/rooms/lib/roomDirectory'

/**
 * How a room is used: in service, under maintenance or out of service, and
 * whether it joins the weekly timetable, is booked for events, and is open
 * to wheelchairs. A new room's kind sets the first two until they are set.
 */
const KEY = 'pages.roomsManagement.file'
const FLAGS = ['is_schedulable', 'is_bookable', 'is_accessible']
const ICONS = {
  available: 'bi bi-check2-circle',
  maintenance: 'bi bi-tools',
  unavailable: 'bi bi-slash-circle',
}

defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()

const statuses = computed(() =>
  ROOM_STATUSES.map((value) => ({
    value,
    icon: ICONS[value],
    label: t(`${KEY}.statuses.${value}`),
    hint: t(`${KEY}.statusHints.${value}`),
  })),
)
</script>
