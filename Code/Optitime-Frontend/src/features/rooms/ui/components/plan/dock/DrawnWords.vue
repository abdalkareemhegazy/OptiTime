<template>
  <form ref="form" class="drawn" novalidate @submit.prevent="plan.keep()">
    <DockHead :icon="icon">
      <template #title>
        {{ title }}
        <span v-if="editor.draft.code" class="ot-code" dir="ltr">{{ editor.draft.code }}</span>
      </template>
      {{ t(`${KEY}.writes.${editor.mode}`) }}
    </DockHead>

    <div class="drawn__fields">
      <RoomTypeField v-if="editor.kind === 'room'" class="is-short" :editor="editor" plain />
      <AppTextField
        v-for="field in FIELDS[editor.kind]"
        :key="field.name"
        :class="{ 'is-short': field.short }"
        :error="editor.errors[field.name]"
        :hint="field.name === 'capacity' ? exam({ examCapacity: editor.draft.exam_capacity }) : ''"
        :label="t(field.label)"
        :model-value="`${editor.draft[field.name]}`"
        v-bind="field.is"
        @update:model-value="editor.setField(field.name, $event)"
      />
    </div>

    <p v-if="wrong" :key="plan.refusals.value" class="ot-field__error drawn__wrong" role="alert">
      <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>{{ wrong }}
    </p>

    <footer class="drawn__foot">
      <AppButton icon="bi bi-card-list" size="small" variant="quiet" @click="editor.toFile()">
        {{ t(`${KEY}.toFile`) }}
      </AppButton>
      <AppButton :disabled="editor.saving" size="small" @click="plan.letGo()">
        {{ t('common.actions.cancel') }}
      </AppButton>
      <AppButton
        icon="bi bi-check2"
        :loading="editor.saving"
        size="small"
        type="submit"
        variant="primary"
      >
        {{
          editor.mode === 'create'
            ? t(`pages.roomsManagement.file.create.${editor.kind}`)
            : t('common.file.save')
        }}
      </AppButton>
    </footer>
  </form>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import DockHead from '@/components/register/DockHead.vue'
import { NAME_MAX, PLACE_CODE_MAX } from '@/features/rooms/lib/placeDrafts'
import { KIND_ICONS } from '@/features/rooms/lib/placeView'
import { iconForType } from '@/features/rooms/lib/roomDirectory'
import { ROOM_NAME_MAX } from '@/features/rooms/lib/roomDrafts'
import { usePlan } from '@/features/rooms/model/composables/usePlan'
import { useRoomWords } from '@/features/rooms/model/composables/useRoomWords'
import RoomTypeField from '@/features/rooms/ui/components/file/RoomTypeField.vue'

/**
 * The words of what is being drawn, few enough to write beside the drawing:
 * they are on it as they are written, and the rest is in its file. Another
 * press over words not kept yet has the card say so.
 */
const PAGE = 'pages.roomsManagement'
const KEY = `${PAGE}.plan.dock`

const names = (most) => [
  { name: 'name_ar', label: 'common.file.nameAr', is: { rtl: true, maxlength: most } },
  { name: 'name_en', label: 'common.file.nameEn', is: { ltr: true, maxlength: most } },
]
/** A number of a few digits; two short fields share a line on a phone. */
const whole = (name, label, most) => ({
  name,
  label: `${PAGE}.file.${label}`,
  short: true,
  is: { type: 'number', ltr: true, maxlength: most },
})
const code = {
  name: 'code',
  label: 'common.file.code',
  short: true,
  is: { ltr: true, maxlength: PLACE_CODE_MAX, spellcheck: 'false' },
}
const FIELDS = {
  room: [whole('capacity', 'capacity', 4), ...names(ROOM_NAME_MAX)],
  building: [...names(NAME_MAX), code, whole('floors_count', 'floors', 3)],
  campus: [...names(NAME_MAX), code],
}

/** What the fields only a room's file has are called there. */
const IN_FILE = {
  code: 'common.file.code',
  exam_capacity: `${PAGE}.file.examCapacity`,
  floor: `${PAGE}.file.floor`,
  seat_rows: `${PAGE}.file.groups.seatMap`,
  features: `${PAGE}.file.groups.features`,
}

const { t, floor, exam } = useRoomWords()
const plan = usePlan()
const { editor } = plan

const icon = computed(() =>
  editor.kind === 'room' ? iconForType(editor.draft.type) : KIND_ICONS[editor.kind],
)
const title = computed(() => {
  if (editor.mode === 'edit') return t(`${PAGE}.details.edit.${editor.kind}`)
  const at = editor.kind === 'room' && floor(editor.draft.floor)
  return at ? t(`${PAGE}.plan.addRoom`, { place: at }) : t(`${PAGE}.new.${editor.kind}`)
})

/** What the server refused, words not kept that another press would lose, or what is wrong in a field only the file has. */
const wrong = computed(() => {
  if (editor.serverError) return editor.serverError
  if (refused.value && editor.dirty) return t(`${KEY}.notKept`)
  const here = FIELDS[editor.kind].map((field) => field.name)
  const elsewhere = Object.keys(IN_FILE).find((key) => editor.errors[key] && !here.includes(key))
  return elsewhere
    ? t(`${KEY}.wrongInFile`, { field: t(IN_FILE[elsewhere]), problem: editor.errors[elsewhere] })
    : ''
})
const refused = ref(false)
watch(plan.refusals, () => (refused.value = true))

/* Written at once, where writing does not bring a keyboard over the drawing. */
const form = ref(null)
onMounted(() => plan.drags.value && form.value.querySelector('input')?.select())
</script>

<style scoped>
.drawn {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
}

.drawn__fields {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr));
  align-items: start;
  gap: var(--ot-s-3) var(--ot-s-4);
}

.drawn__wrong {
  animation: ot-nudge 360ms var(--ot-ease-out);
}

.drawn__foot {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
}

/* What else there is to say of it is apart from the two that end it. */
.drawn__foot > :first-child {
  margin-inline-end: auto;
}

@container register (max-width: 560px) {
  .drawn__fields {
    grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
  }

  .drawn__fields > :not(.is-short) {
    grid-column: 1 / -1;
  }

  .drawn__foot > :first-child {
    flex-basis: 100%;
  }

  .drawn__foot > :not(:first-child) {
    flex: 1;
  }
}
</style>
