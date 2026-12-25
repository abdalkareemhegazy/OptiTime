<template>
  <div class="ot-page">
    <PlansHead @create="editor.openCreate()" />

    <div class="ot-register">
      <FolderTabs
        :chosen="shown.college"
        :tabs="colleges.list"
        :total="colleges.total"
        @pick="pickCollege"
      />
      <section class="ot-paper" :aria-label="t(`${KEY}.title`)">
        <FolderChips
          v-if="college && college.departments.length > 1"
          :chosen="shown.department"
          :folder="college"
          @pick="shown.department = $event"
        />
        <RegisterBar
          v-model:q="shown.q"
          :chips="chips"
          :placeholder="t(`${KEY}.search`)"
          :shown="counted(`${KEY}.shown`, visible.length, { zero: true })"
          @clear="clear"
          @remove="shown[$event] = ''"
        />
        <PlansList @create="editor.openCreate($event)" />
      </section>
    </div>
  </div>

  <PlanFile :editor="editor" />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import FolderChips from '@/components/register/FolderChips.vue'
import FolderTabs from '@/components/register/FolderTabs.vue'
import RegisterBar from '@/components/register/RegisterBar.vue'
import { usePlanEditor } from '@/features/plans/model/composables/usePlanEditor'
import { usePlansRegister } from '@/features/plans/model/composables/usePlansRegister'
import PlanFile from '@/features/plans/ui/components/file/PlanFile.vue'
import PlansHead from '@/features/plans/ui/components/register/PlansHead.vue'
import PlansList from '@/features/plans/ui/components/register/PlansList.vue'
import { useCounted } from '@/lib/useCounted'

/**
 * The study plans: a plan for each programme, followed by its students by
 * the year they were admitted. The head answers whether every open programme
 * has an approved one; the table holds the plans under their programmes, a
 * press in each for another; a plan pressed opens on its own page.
 */
const KEY = 'pages.plans'

const { t } = useI18n()
const counted = useCounted()

const { shown, asking, clear, pickCollege, visible, colleges, college } = usePlansRegister()
const editor = usePlanEditor()

const NARROWED = {
  q: (words) => words,
  department: (id) => college.value?.departments.find((one) => one.id === id)?.name,
  state: (key) => t(`${KEY}.states.${key}`),
  reason: (key) => t(`${KEY}.reasons.${key}`),
}
const chips = computed(() =>
  asking
    .filter((key) => shown[key] && NARROWED[key])
    .map((key) => ({ key, text: NARROWED[key](shown[key]) }))
    .filter((chip) => chip.text),
)
</script>
