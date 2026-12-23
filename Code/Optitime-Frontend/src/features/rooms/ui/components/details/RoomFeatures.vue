<template>
  <div class="ot-about">
    <AppButton
      v-if="can.room.update.value"
      class="ot-facts__press"
      icon="bi bi-pencil"
      size="small"
      variant="ghost"
      @click="desk.editor.openRow(view, { part: 'features' })"
    >
      {{ t(`${KEY}.change`) }}
    </AppButton>

    <AppEmpty
      v-if="!view.features.length"
      icon="bi bi-stars"
      :text="t(`${KEY}.noneText`)"
      :title="t(`${KEY}.none`)"
    />
    <ul v-else class="ot-list">
      <li
        v-for="(feature, index) in view.features"
        :key="feature.id"
        class="ot-row"
        :style="{ '--i': index }"
      >
        <span class="ot-row__mark" aria-hidden="true"><i :class="feature.icon"></i></span>
        <span class="ot-row__body">
          <span class="ot-row__title">{{ feature.name }}</span>
        </span>
        <span class="ot-row__end">{{ counted(`${KEY}.units`, feature.quantity) }}</span>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import { usePlacesDesk } from '@/features/rooms/model/composables/usePlaceActions'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { useCounted } from '@/lib/useCounted'

/** What a room offers, each with how many: the timetable matches a section's needs with these. */
const KEY = 'pages.roomsManagement.details.features'

defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const counted = useCounted()
const { can } = usePlaces()
const desk = usePlacesDesk()
</script>
