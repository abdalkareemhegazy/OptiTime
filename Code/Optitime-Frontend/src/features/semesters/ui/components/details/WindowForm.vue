<template>
  <section
    ref="nest"
    class="ot-form__nest is-full"
    :aria-label="t(`${KEY}.${windows.draft.id ? 'editTitle' : 'newTitle'}`)"
  >
    <div class="ot-form__grid">
      <AppTextField
        v-for="moment in MOMENTS"
        :key="moment"
        :error="windows.errors[moment]"
        :label="t(`${KEY}.${moment}`)"
        :model-value="windows.draft[moment]"
        type="datetime-local"
        @update:model-value="windows.setField(moment, $event)"
      />
    </div>
    <AppTextField
      :error="windows.errors.notes"
      :label="t(`${KEY}.notes`)"
      :maxlength="500"
      :model-value="windows.draft.notes"
      optional
      :placeholder="t(`${KEY}.notesPlaceholder`)"
      @update:model-value="windows.setField('notes', $event)"
    />
    <label class="ot-switch">
      <AppToggleSwitch
        :model-value="windows.draft.is_active"
        @update:model-value="windows.setField('is_active', $event)"
      />
      <span
        ><b>{{ t(`${KEY}.active`) }}</b></span
      >
    </label>
    <p v-if="windows.serverError" class="ot-note is-danger" role="alert">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>{{ windows.serverError }}
    </p>
    <div class="ot-form__actions">
      <AppButton variant="quiet" @click="windows.cancelForm()">{{ t(`${KEY}.cancel`) }}</AppButton>
      <AppButton icon="bi bi-check2" :loading="windows.saving" variant="primary" @click="save">
        {{ t(`${KEY}.${windows.draft.id ? 'save' : 'add'}`) }}
      </AppButton>
    </div>
  </section>
</template>

<script setup>
import { ref } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import { showFirstWrong } from '@/lib/showFirstWrong'

/** A window written in place under its kind: when it opens and closes, a note, and whether it is on. */
const KEY = 'pages.semestersManagement.windows.form'
const MOMENTS = ['starts', 'ends']

const props = defineProps({
  /** The reactive object useSemesterWindows returns. */
  windows: { type: Object, required: true },
})

const { t } = useTermWords()
const nest = ref(null)

async function save() {
  await props.windows.save()
  showFirstWrong(nest.value)
}
</script>
