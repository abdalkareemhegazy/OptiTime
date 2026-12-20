<template>
  <div class="ot-form">
    <!-- How many it seats, at a lecture and at an exam -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.seats`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.seatsHint`) }}</p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          :error="editor.errors.capacity"
          icon="bi bi-people"
          :label="t(`${KEY}.capacity`)"
          ltr
          :maxlength="4"
          :model-value="String(editor.draft.capacity)"
          type="number"
          @update:model-value="editor.setField('capacity', $event)"
        />
        <AppTextField
          :error="editor.errors.exam_capacity"
          :hint="t(`${KEY}.examHint`)"
          icon="bi bi-pencil-square"
          :label="t(`${KEY}.examCapacity`)"
          ltr
          :maxlength="4"
          :model-value="String(editor.draft.exam_capacity)"
          type="number"
          @update:model-value="editor.setField('exam_capacity', $event)"
        />
      </div>
    </section>

    <!-- How its seats stand, for seating an exam -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.seatMap`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.seatMapHint`) }}</p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          v-for="field in LINES"
          :key="field"
          :error="field === 'seat_rows' ? editor.errors.seat_rows : ''"
          :label="t(`${KEY}.${field}`)"
          ltr
          :maxlength="3"
          :model-value="String(editor.draft[field])"
          optional
          type="number"
          @update:model-value="editor.setField(field, $event)"
        />
      </div>
      <p v-if="map" class="ot-note"><i class="bi bi-grid-3x3" aria-hidden="true"></i>{{ map }}</p>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppTextField from '@/components/common/AppTextField.vue'
import { number } from '@/lib/formats'

/**
 * A room's seats: how many at a lecture, how many at an exam (half, or all
 * in an exam hall, until it is typed), and the rows and columns they stand
 * in, which an exam's seating follows.
 */
const KEY = 'pages.roomsManagement.file'
const LINES = ['seat_rows', 'seat_columns']

const props = defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()

/** The seats the map gives, beside the exam's. */
const map = computed(() => {
  const { seat_rows: rows, seat_columns: columns, exam_capacity: exam } = props.editor.draft
  if (!Number.isInteger(rows) || !Number.isInteger(columns)) return ''
  return t(`${KEY}.mapSays`, { count: number(rows * columns), exam: number(Number(exam) || 0) })
})
</script>
