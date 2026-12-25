<template>
  <template v-if="course.external">
    <p class="ot-form__hint">{{ t(`${KEY}.outside`) }}</p>
    <AppButton icon="bi bi-plus-lg" variant="primary" @click="board.join(course.id)">
      {{ t(`${KEY}.join`, { group: board.groupName(board.into) }) }}
    </AppButton>
  </template>
  <template v-else>
    <AppSelectField
      icon="bi bi-collection"
      :label="t(`${KEY}.groupOf`)"
      :model-value="course.group ?? ''"
      @update:model-value="board.regroup(course.id, $event)"
    >
      <option v-for="group in board.groups" :key="group.key" :value="group.key">
        {{ localName(group) || t(`${KEY}.unnamed`) }}
      </option>
    </AppSelectField>
    <AppSelectField
      v-if="course.fresh && departments.length > 1"
      icon="bi bi-diagram-3"
      :label="t(`${KEY}.department`)"
      :model-value="course.department_id"
      @update:model-value="board.write(course.id, { department_id: $event })"
    >
      <GroupedOptions :groups="departments" />
    </AppSelectField>
    <AppButton class="leave" icon="bi bi-box-arrow-up-left" @click="board.leave(course.id)">
      {{ t(`${KEY}.leave`) }}
    </AppButton>
  </template>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { localName } from '@/lib/names'

/**
 * What a course is to the plan, on its card: of a group, or outside the plan
 * and needed by one of its courses. A new one says whose department makes it.
 */
const KEY = 'pages.plans.board'

defineProps({ course: { type: Object, required: true } })

const { t } = useI18n()
const board = useBoard()

/** The departments this person may make a course in, under their colleges. */
const departments = computed(() => {
  const { places, adds_in: adds } = board.answer
  return places
    .map((college) => ({
      label: localName(college),
      options: college.departments
        .filter((one) => adds === null || adds.includes(one.id))
        .map((one) => ({ value: one.id, label: localName(one) })),
    }))
    .filter((group) => group.options.length)
})
</script>

<style scoped>
.leave {
  justify-self: start;
}
</style>
