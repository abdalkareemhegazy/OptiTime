<template>
  <RegisterHead :answer="answer">
    <template #line>
      <i class="bi bi-signpost-split" aria-hidden="true"></i>
      <span>{{
        department ? t(`${KEY}.lineOf`, { name: department.name }) : t(`${KEY}.line`)
      }}</span>
    </template>

    <template #actions>
      <div class="ot-presses">
        <RequirementsGuide />
        <p v-if="mayDraw && phone" class="wider">
          <i class="bi bi-laptop" aria-hidden="true"></i>
          <span>{{ t(`${KEY}.board.wider`) }}</span>
        </p>
        <AppButton
          v-else-if="mayDraw && own.length"
          icon="bi bi-pencil"
          variant="primary"
          @click="emit('draw')"
        >
          {{ t(`${KEY}.board.open`) }}
        </AppButton>
      </div>
    </template>

    <template v-if="own.length">
      <RegisterFigures
        :chosen="shown.kind || 'all'"
        :figures="figures"
        :label="t(`${KEY}.figures.label`)"
        @pick="pick('kind', $event === 'all' ? '' : $event)"
      />
      <RegisterReasons
        :chosen="shown.lack"
        :reasons="reasons"
        :title="t(`${KEY}.lacks.title`)"
        @pick="pick('lack', $event)"
      />
    </template>
  </RegisterHead>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import RegisterFigures from '@/components/register/RegisterFigures.vue'
import RegisterHead from '@/components/register/RegisterHead.vue'
import RegisterReasons from '@/components/register/RegisterReasons.vue'
import { useRequirements } from '@/features/requirements/model/composables/useRequirementsMap'
import RequirementsGuide from '@/features/requirements/ui/components/RequirementsGuide.vue'
import { useCounted } from '@/lib/useCounted'

/**
 * The head of the requirements: whether every course comes after what it
 * needs, how many need something and how many open something, and what no
 * student could meet. With no course yet, the press that begins is under it.
 */
const KEY = 'pages.requirements'
const LOOKS = {
  all: { icon: 'bi bi-journal-bookmark' },
  needing: { icon: 'bi bi-lock', tone: 'var(--ot-brand-600)' },
  free: { icon: 'bi bi-unlock', tone: 'var(--ot-success)' },
  opening: { icon: 'bi bi-signpost-split', tone: 'var(--ot-seal)' },
}

const props = defineProps({
  /** Whether these requirements are theirs to draw. */
  mayDraw: { type: Boolean, default: false },
  /** Too narrow to draw on: where it can be done is said instead. */
  phone: { type: Boolean, default: false },
})
const emit = defineEmits(['draw'])

const { t } = useI18n()
const counted = useCounted()
const { map, own, plan, department, kinds, lacks, shown, pick } = useRequirements()

const answer = computed(() => {
  if (!map.value) return null
  if (!own.value.length) {
    return {
      key: 'empty',
      tone: 'quiet',
      icon: 'bi bi-signpost-split',
      title: t(`${KEY}.head.empty`),
      text: t(`${KEY}.head.emptyText`),
    }
  }
  const wrong = own.value.filter((course) => course.lacks.length).length
  if (wrong) {
    return {
      key: `wrong ${wrong}`,
      tone: 'held',
      icon: 'bi bi-exclamation-lg',
      title: counted(`${KEY}.head.wrong`, wrong),
      text: t(`${KEY}.head.wrongText`),
    }
  }
  if (!map.value.links.length) {
    return {
      key: 'none',
      tone: 'quiet',
      icon: 'bi bi-signpost-split',
      title: t(`${KEY}.head.none`),
      text: t(`${KEY}.head.${props.mayDraw && !props.phone ? 'noneDraw' : 'noneText'}`),
    }
  }
  return {
    key: 'ready',
    tone: 'ready',
    icon: 'bi bi-check-lg',
    title: t(`${KEY}.head.ready`),
    text: t(`${KEY}.head.readyText`, {
      run: counted(`${KEY}.courses`, map.value.longest.length),
      course: map.value.key?.name ?? '',
    }),
  }
})

const figures = computed(() =>
  [{ key: 'all', count: own.value.length }, ...kinds.value].map(({ key, count }) => ({
    key,
    count,
    ...LOOKS[key],
    label: t(`${KEY}.figures.${key === 'all' && plan.value ? 'allPlan' : key}`),
    note: t(`${KEY}.figures.${key}Note`),
  })),
)
const reasons = computed(() =>
  lacks.value.map((lack) => ({ ...lack, label: t(`${KEY}.lacks.${lack.key}`) })),
)
</script>

<style scoped>
.wider {
  display: flex;
  gap: var(--ot-s-2);
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}
</style>
