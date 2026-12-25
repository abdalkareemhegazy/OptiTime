<template>
  <div v-if="group" class="ot-form">
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ localName(group) || t('pages.plans.board.unnamed') }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.${required ? 'requiredHint' : 'electiveHint'}`) }}</p>
      </header>
      <AppSelectField
        icon="bi bi-collection"
        :label="t(`${KEY}.type`)"
        :model-value="group.type"
        @update:model-value="write({ type: $event })"
      >
        <option v-for="type in TYPES" :key="type" :value="type">
          {{ t(`pages.plans.types.${type}`) }}
        </option>
      </AppSelectField>
      <AppTextField
        :label="t('pages.plans.file.nameAr')"
        :maxlength="150"
        :model-value="group.name_ar"
        @update:model-value="write({ name_ar: $event })"
      />
      <AppTextField
        :label="t('pages.plans.file.nameEn')"
        ltr
        :maxlength="150"
        :model-value="group.name_en"
        @update:model-value="write({ name_en: $event })"
      />
      <AppTextField
        :hint="t(`${KEY}.${required ? 'minRequired' : 'minElective'}`)"
        inputmode="numeric"
        :label="t(`${KEY}.min`)"
        ltr
        :maxlength="3"
        :model-value="String(group.min)"
        @update:model-value="write({ min: whole($event) })"
      >
        <template v-if="held !== Number(group.min)" #aside>
          <button type="button" class="ot-link" @click="write({ min: held })">
            {{ t(`${KEY}.fill`, { hours: counted('pages.plans.hours', held, { zero: true }) }) }}
          </button>
        </template>
      </AppTextField>
      <div class="order">
        <AppButton
          icon="bi bi-arrow-up"
          size="small"
          variant="quiet"
          @click="board.moveGroup(groupKey, -1)"
        >
          {{ t(`${KEY}.up`) }}
        </AppButton>
        <AppButton
          icon="bi bi-arrow-down"
          size="small"
          variant="quiet"
          @click="board.moveGroup(groupKey, 1)"
        >
          {{ t(`${KEY}.down`) }}
        </AppButton>
      </div>
    </section>

    <section class="ot-form__group">
      <h4 class="ot-form__title">{{ t(`${KEY}.remove`) }}</h4>
      <AppSelectField
        v-if="count"
        :label="counted(`${KEY}.theirs`, count)"
        :model-value="to"
        @update:model-value="to = $event"
      >
        <option v-for="other in others" :key="other.key" :value="other.key">
          {{ t(`${KEY}.moveTo`, { group: localName(other) }) }}
        </option>
        <option value="">{{ t(`${KEY}.letGo`) }}</option>
      </AppSelectField>
      <AppButton
        class="remove"
        icon="bi bi-trash3"
        variant="danger"
        @click="board.dropGroup(groupKey, to)"
      >
        {{ t(`${KEY}.removeGroup`) }}
      </AppButton>
    </section>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/**
 * A group of the plan: its type, its names, the hours a student takes from
 * it, its place among the others; and taking it out, its courses going to
 * another group or out of the plan.
 */
const KEY = 'pages.plans.board.group'
const TYPES = [
  'university_required',
  'university_elective',
  'faculty_required',
  'faculty_elective',
  'major_required',
  'major_elective',
  'free_elective',
]

const props = defineProps({ groupKey: { type: String, required: true } })

const { t } = useI18n()
const counted = useCounted()
const board = useBoard()

const group = computed(() => board.groups.find((one) => one.key === props.groupKey))
const required = computed(() => board.isRequired(group.value))
const held = computed(() => board.held(props.groupKey))
const count = computed(
  () =>
    [...board.drawing.courses.values()].filter(
      (course) => !course.external && course.group === props.groupKey,
    ).length,
)
const others = computed(() => board.groups.filter((one) => one.key !== props.groupKey))
/** Where its courses go when it is taken out: another group like it, if there is one. */
const to = ref('')
watch(
  others,
  (now) => {
    if (now.some((one) => one.key === to.value)) return
    to.value = (now.find((one) => board.isRequired(one) === required.value) ?? now[0])?.key ?? ''
  },
  { immediate: true },
)

const whole = (value) => {
  const number = Number.parseInt(value, 10)
  return Number.isNaN(number) ? 0 : Math.max(0, number)
}
const write = (what) => board.writeGroup(props.groupKey, what)
</script>

<style scoped>
.order {
  display: flex;
  gap: var(--ot-s-2);
}

.remove {
  justify-self: start;
}
</style>
