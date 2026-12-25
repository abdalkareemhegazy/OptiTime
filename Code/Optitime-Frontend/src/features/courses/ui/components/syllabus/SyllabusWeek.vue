<template>
  <section
    class="week"
    :class="{ 'is-empty': !week.topics.length, 'is-beyond': week.beyond }"
    :data-week="week.week"
  >
    <header class="week__head">
      <h3 class="week__title">{{ t(`${KEY}.week`, { n: week.week }) }}</h3>
      <span v-if="week.topics.length" class="ot-badge is-brand is-plain">{{
        week.topics.length
      }}</span>
      <span v-if="week.beyond" class="ot-badge is-warning">{{
        t(`${KEY}.beyond`, { total: guide })
      }}</span>
      <AppButton
        v-if="!ed.readOnly && !ed.full"
        class="week__add"
        :aria-label="t(`${KEY}.addTo`, { n: week.week })"
        icon="bi bi-plus-lg"
        size="small"
        variant="quiet"
        @click="add"
      >
        {{ t(`${KEY}.add`) }}
      </AppButton>
    </header>

    <ol v-if="week.topics.length" class="week__topics">
      <SyllabusTopic
        v-for="(topic, index) in week.topics"
        :key="topic.key"
        :ed="ed"
        :index="index"
        :last="index === week.topics.length - 1"
        :topic="topic"
        :week="week.week"
        :weeks="weeks"
      />
    </ol>
    <p v-else class="week__none">{{ t(`${KEY}.noTopic`) }}</p>
  </section>
</template>

<script setup>
import { nextTick } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import SyllabusTopic from '@/features/courses/ui/components/syllabus/SyllabusTopic.vue'
import { intoSight } from '@/lib/motion/intoSight'

/** One week of the term: its topics in the order taught, and a press to add one. */
const KEY = 'pages.coursesManagement.syllabus'

const props = defineProps({
  ed: { type: Object, required: true },
  /** @type {{ week: number, beyond: boolean, topics: Array<any> }} */
  week: { type: Object, required: true },
  /** The weeks the term teaches. */
  guide: { type: Number, required: true },
  /** How many weeks a topic may move to. */
  weeks: { type: Number, required: true },
})

const { t } = useI18n()

/** A new topic, its title ready to type. */
async function add() {
  const key = props.ed.addTopic(props.week.week)
  if (!key) return
  await nextTick()
  const box = document.querySelector(`[data-topic="${key}"] input`)
  intoSight(box)
  box?.focus({ preventScroll: true })
}
</script>

<style scoped>
.week {
  display: grid;
  gap: var(--ot-s-1);
  padding: var(--ot-s-3) var(--ot-s-4);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  scroll-margin-block-start: var(--ot-s-4);
}

.week.is-empty {
  border-style: dashed;
  background: var(--ot-surface-2);
}

.week.is-beyond {
  border-color: color-mix(in srgb, var(--ot-warning) 45%, var(--ot-border));
}

.week__head {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
}

.week__title {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
}

.week__add {
  margin-inline-start: auto;
}

.week__topics {
  margin: 0;
  padding: 0;
  list-style: none;
}

.week__none {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-faint);
}
</style>
