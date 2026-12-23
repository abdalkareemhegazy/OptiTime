<template>
  <div class="ot-about">
    <p class="ot-note">
      <i class="bi bi-info-circle" aria-hidden="true"></i>{{ t(`${KEY}.rule`) }}
    </p>

    <RegisterWait v-if="turns.loading && !turns.info" :rows="4" />
    <p v-else-if="turns.loadFailed" class="ot-note is-danger">
      <i class="bi bi-wifi-off" aria-hidden="true"></i>{{ t(`${KEY}.loadFailed`) }}
      <AppButton size="small" variant="quiet" @click="turns.reload()">
        {{ t(`${M}.empty.retry`) }}
      </AppButton>
    </p>

    <template v-else-if="turns.info">
      <p v-if="!turns.hasWindow" class="ot-note is-warning">
        <i class="bi bi-calendar-x" aria-hidden="true"></i>
        <span
          ><b>{{ t(`${KEY}.noWindowTitle`) }}</b> {{ t(`${KEY}.noWindowText`) }}</span
        >
      </p>

      <dl class="ot-facts">
        <div
          v-for="(fact, index) in facts"
          :key="fact.label"
          class="ot-facts__item"
          :style="{ '--i': index }"
        >
          <dt>{{ fact.label }}</dt>
          <dd>{{ fact.value }}</dd>
        </div>
      </dl>

      <section v-if="turns.rows.length" class="ot-about">
        <h3 class="ot-paper__title">
          <i class="bi bi-list-ol" aria-hidden="true"></i>{{ t(`${KEY}.listTitle`) }}
        </h3>
        <ol class="ot-bars">
          <li
            v-for="(row, index) in turns.rows"
            :key="row.key"
            class="ot-bars__item"
            :style="{ '--i': index, '--p': share(row.count) }"
          >
            <b>{{ number(index + 1) }}. {{ localName(row, locale) || t(`${KEY}.untitled`) }}</b>
            <b>{{ counted(`${M}.students`, row.count, { zero: true }) }}</b>
            <span class="ot-bars__bar" aria-hidden="true"><span></span></span>
            <span class="ot-bars__sub">{{ rowLine(row) }}</span>
          </li>
        </ol>
        <p v-if="turns.counts.unmatched" class="ot-note is-warning">
          <i class="bi bi-person-exclamation" aria-hidden="true"></i>
          {{ counted(`${KEY}.unmatched`, turns.counts.unmatched, {}, { last: lastName }) }}
        </p>
      </section>
      <p v-else-if="turns.hasWindow" class="ot-note">
        <i class="bi bi-people" aria-hidden="true"></i
        >{{ missing(`${KEY}.empty`, turns.editable && `${KEY}.emptyAdd`) }}
      </p>

      <p v-if="view.closed" class="ot-note">
        <i class="bi bi-lock" aria-hidden="true"></i>{{ t(`${KEY}.closedNote`) }}
      </p>
      <AppButton
        v-else-if="turns.editable && turns.hasWindow"
        class="go"
        icon="bi bi-pencil"
        variant="primary"
        @click="turns.edit()"
      >
        {{ t(`${KEY}.${turns.rows.length ? 'edit' : 'start'}`) }}
      </AppButton>
    </template>

    <TurnsFile v-if="turns.editable" :turns="turns" />
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { describeCriteria } from '@/features/semesters/lib/priorityGroups'
import { sayMoment } from '@/features/semesters/lib/windows'
import { usePriorityGroups } from '@/features/semesters/model/composables/usePriorityGroups'
import { useTerms } from '@/features/semesters/model/composables/useTermRegister'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import TurnsFile from '@/features/semesters/ui/components/file/TurnsFile.vue'
import { factLine, number } from '@/lib/formats'
import { localName } from '@/lib/names'

/**
 * The turns a term's students register in: who goes first and when, and how
 * many students each turn takes; changed in a file of their own.
 */
const M = 'pages.semestersManagement'
const KEY = `${M}.turns`

const props = defineProps({ view: { type: Object, required: true } })

const { t, locale, counted, missing } = useTermWords()
const { can } = useTerms()
const turns = usePriorityGroups({ can })
turns.show(props.view)

const facts = computed(() => [
  {
    label: t(`${KEY}.stats.eligible`),
    value: counted(`${M}.students`, turns.counts.eligible, { zero: true }),
  },
  {
    label: t(`${KEY}.stats.groups`),
    value: counted(`${KEY}.count`, turns.rows.length, { zero: true }),
  },
])

const most = computed(() => Math.max(1, ...turns.rows.map((row) => row.count)))
const share = (count) => count / most.value

const lastName = computed(() => {
  const last = turns.rows.at(-1)
  return last ? localName(last, locale.value) : ''
})

/** When a turn opens, and who belongs to it. */
const rowLine = (row) =>
  factLine([
    row.opens
      ? t(`${KEY}.opensAt`, { at: sayMoment(row.opens, locale.value) })
      : t(`${KEY}.noMoment`),
    describeCriteria(row.criteria, t, KEY, locale.value),
  ])
</script>

<style scoped>
.go {
  justify-self: start;
}
</style>
