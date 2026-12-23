<template>
  <div class="ot-about">
    <p v-for="lack in view.lacks" :key="lack" class="ot-note is-danger">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
      {{ t(`${KEY}.lacks.${lack}.${view.kind}`) }}
    </p>

    <dl class="ot-facts">
      <div
        v-for="(fact, index) in facts"
        :key="fact.label"
        class="ot-facts__item"
        :style="{ '--i': index }"
      >
        <dt>{{ fact.label }}</dt>
        <dd>
          <button v-if="fact.open" type="button" class="ot-link" @click="shown.open = fact.open">
            {{ fact.value }}
          </button>
          <span v-else :dir="fact.ltr ? 'ltr' : undefined">{{ fact.value }}</span>
        </dd>
      </div>
    </dl>

    <!-- Rarely done, under what it is. -->
    <div v-if="may.update || may.delete" class="ot-about__more">
      <AppButton
        v-if="may.update"
        :icon="view.isOpen ? 'bi bi-slash-circle' : 'bi bi-arrow-counterclockwise'"
        :loading="desk.busy.value === keyOf(view)"
        variant="quiet"
        @click="desk.setOpen(view, !view.isOpen)"
      >
        {{ t(`${KEY}.${view.isOpen ? 'close' : 'reopen'}`) }}
      </AppButton>
      <AppButton
        v-if="may.delete"
        icon="bi bi-trash3"
        variant="danger"
        @click="desk.askDelete(view)"
      >
        {{ t(`${KEY}.delete`) }}
      </AppButton>
      <p v-if="may.update && view.isOpen" class="ot-about__hint">
        {{ t(`${KEY}.closeHint.${view.kind}`) }}
      </p>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { keyOf } from '@/features/organization/lib/structureRegister'
import { useStructureDesk } from '@/features/organization/model/composables/useStructureActions'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/**
 * What a faculty, department or office is and holds, a line each, with what
 * an open one lacks said first; what it is under opens from here.
 */
const PAGE = 'pages.organization'
const KEY = `${PAGE}.details`
/** What each kind counts, in the order it is read. */
const FIGURES = {
  faculty: ['departments', 'programs', 'students', 'teachers', 'courses'],
  department: ['programs', 'students', 'teachers', 'courses', 'members'],
  unit: ['children', 'members'],
}

const props = defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const counted = useCounted()
const { can, shown } = useStructure()
const desk = useStructureDesk()

const may = computed(() => ({
  update: can[props.view.kind].update.value,
  delete: can[props.view.kind].delete.value,
}))

const said = (value) => value || t(`${KEY}.notSaid`)
const building = (row) => (row.building ? `${row.building.code} · ${localName(row.building)}` : '')

/** What only one kind has to say of itself. */
const OWN = {
  faculty: (row) => [
    ['years', counted(`${PAGE}.years`, row.studying_level)],
    ['hours', row.graduation_hours ? counted(`${PAGE}.hours`, row.graduation_hours) : said('')],
    ['building', said(building(row))],
  ],
  department: () => [],
  unit: (row) => [
    ['building', said(building(row))],
    ['email', said(row.email), { ltr: Boolean(row.email) }],
    ['phone', said(row.phone), { ltr: Boolean(row.phone) }],
  ],
}

const facts = computed(() => {
  const { view } = props
  const above = view.above
    ? [
        [
          `above.${view.kind}`,
          view.aboveName,
          { open: `${view.kind === 'unit' ? 'unit' : 'faculty'}:${view.above.id}` },
        ],
      ]
    : view.kind === 'unit'
      ? [['above.unit', t(`${KEY}.atTop`)]]
      : []
  return [
    ...above,
    ...OWN[view.kind](view.row),
    ...FIGURES[view.kind].map((key) => [
      key,
      counted(`${PAGE}.${key}`, view.counts[key] ?? 0, { zero: true }),
    ]),
    ...(view.altName ? [['altName', view.altName]] : []),
  ].map(([key, value, more = {}]) => ({ label: t(`${KEY}.facts.${key}`), value, ...more }))
})
</script>
