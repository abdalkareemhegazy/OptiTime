<template>
  <div ref="root" class="spec">
    <AppSelectField
      :error="editor.errors.specialization_id"
      icon="bi bi-bookmark"
      :label="t(`${KEY}.specialization`)"
      :model-value="editor.draft.specialization_id"
      @update:model-value="editor.setField('specialization_id', $event)"
    >
      <option value="">{{ t(`${KEY}.chooseSpecialization`) }}</option>
      <option v-for="one in choices" :key="one.id" :value="one.id">{{ localName(one) }}</option>
    </AppSelectField>

    <!-- One that is missing is written here, under the list, without leaving the file. -->
    <AppButton
      v-if="mayAdd && !adding"
      class="spec__add"
      icon="bi bi-plus-lg"
      size="small"
      @click="openNew"
    >
      {{ t(`${KEY}.newSpecialization`) }}
    </AppButton>
    <Transition name="ot-fold" @after-enter="focusFirst">
      <div v-if="adding" class="ot-fold">
        <section class="ot-form__nest" :aria-labelledby="titleId">
          <header class="ot-form__head">
            <h4 :id="titleId" class="ot-form__title">{{ t('pages.specialities.new') }}</h4>
            <p class="ot-form__hint">{{ t(`${KEY}.newSpecializationHint`) }}</p>
          </header>
          <SpecialityFields :draft="fresh" :errors="errors" :switchable="false" @set="setFresh" />
          <div class="ot-form__actions">
            <AppButton :disabled="saving" variant="quiet" @click="close('.spec__add')">
              {{ t('common.actions.cancel') }}
            </AppButton>
            <AppButton icon="bi bi-check2" :loading="saving" variant="primary" @click="addOne">
              {{ t(`${KEY}.addSpecialization`) }}
            </AppButton>
          </div>
        </section>
      </div>
    </Transition>
  </div>
</template>

<script setup>
import { computed, nextTick, reactive, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import AppButton from '@/components/common/AppButton.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import { useTeachersStore } from '@/features/instructors/model/stores/teachers.store'
import {
  specialityErrorKey,
  specialityFieldErrors,
} from '@/features/specialities/lib/specialityErrors'
import {
  draftOf,
  MAX_CODE,
  MAX_NAME,
  problemsOf,
} from '@/features/specialities/lib/specialityRules'
import { useSpecialitiesStore } from '@/features/specialities/model/stores/specialities.store'
import SpecialityFields from '@/features/specialities/ui/components/file/SpecialityFields.vue'
import { localName } from '@/lib/names'
import { useAuthStore } from '@/store/auth.store'

/**
 * The specializations a teacher may be under: those in use, and the one they
 * have even if it was switched off. One that is missing is added in place,
 * under the list, and chosen for the file.
 */
const KEY = 'pages.teachers.file'

const props = defineProps({ editor: { type: Object, required: true } })

const { t } = useI18n()
const toast = useToast()
const store = useTeachersStore()
const specialities = useSpecialitiesStore()
const auth = useAuthStore()
const root = ref(null)
const titleId = useId()

const choices = computed(() =>
  store.specializations.filter(
    (one) => one.is_active || one.id === props.editor.draft.specialization_id,
  ),
)

const mayAdd = computed(() => auth.hasPermission('specializations.create'))
const adding = ref(false)
const saving = ref(false)
const tried = ref(false)
/** What the server refused, by field, as words' keys. */
const refused = ref({})
const fresh = reactive(draftOf())

/** Each field's mistake in words: what the server refused, and once adding was tried, what it would. */
const errors = computed(() => {
  const found = {
    ...(tried.value
      ? Object.fromEntries(
          Object.entries(problemsOf(fresh, store.specializations)).map(([field, key]) => [
            field,
            `pages.specialities.errors.${key}`,
          ]),
        )
      : {}),
    ...refused.value,
  }
  return Object.fromEntries(
    Object.entries(found).map(([field, key]) => [
      field,
      t(key, { max: field === 'code' ? MAX_CODE : MAX_NAME }),
    ]),
  )
})

function setFresh(field, value) {
  fresh[field] = value
  refused.value = Object.fromEntries(Object.entries(refused.value).filter(([key]) => key !== field))
}

function openNew() {
  Object.assign(fresh, draftOf())
  tried.value = false
  refused.value = {}
  adding.value = true
}

const focusFirst = () => root.value?.querySelector('.ot-form__nest input')?.focus()

/** Closed, the press that opened it, or the list it filled, has the focus again. */
async function close(focus) {
  adding.value = false
  await nextTick()
  root.value?.querySelector(focus)?.focus()
}

async function addOne() {
  if (saving.value) return
  tried.value = true
  if (Object.keys(problemsOf(fresh, store.specializations)).length) return
  saving.value = true
  try {
    const made = await specialities.saveSpeciality(null, fresh)
    store.specializations = [...store.specializations, made]
    // The file carries on with what was just added.
    props.editor.setField('specialization_id', made.id)
    toast.success(t('pages.teachers.toasts.specializationAdded', { name: localName(made) }))
    await close('select')
  } catch (error) {
    refused.value = specialityFieldErrors(error)
    if (!Object.keys(refused.value).length) toast.error(t(specialityErrorKey(error)))
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
.spec {
  display: grid;
  gap: var(--ot-s-2);
}

.spec__add {
  justify-self: start;
}
</style>
