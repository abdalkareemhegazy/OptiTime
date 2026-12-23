<template>
  <AppEmpty
    v-if="!codes.length"
    icon="bi bi-upc"
    :text="t(`${KEY}.codesHint`)"
    :title="t(`${KEY}.codesNone`)"
  >
    <slot />
  </AppEmpty>
  <div v-else class="codes">
    <div class="codes__top">
      <p class="ot-paper__sub">{{ t(`${KEY}.codesHint`) }}</p>
      <slot />
    </div>
    <table class="ot-table codes__table">
      <thead>
        <tr>
          <th scope="col" class="is-code">{{ t(`${KEY}.cols.code`) }}</th>
          <th scope="col">{{ t(`${KEY}.cols.meaning`) }}</th>
          <th v-for="meaning in MEANINGS" :key="meaning" scope="col" class="is-yes">
            {{ t(`${KEY}.meanings.${meaning}`) }}
          </th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="code in codes" :key="code.letter">
          <td>
            <span class="ot-code" dir="ltr">{{ code.letter }}</span>
          </td>
          <td>{{ localText(code, 'description') || '—' }}</td>
          <td
            v-for="meaning in MEANINGS"
            :key="meaning"
            class="is-yes"
            :class="{ 'is-no': !code[meaning] }"
          >
            {{ t(`${KEY}.${code[meaning] ? 'yes' : 'no'}`) }}
            <span v-if="meaning === 'counts_in_gpa' && code[meaning]" dir="ltr">
              ({{ points(code.grade_points) }})
            </span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppEmpty from '@/components/common/AppEmpty.vue'
import { MEANINGS, points } from '@/features/grading/lib/schemeRules'
import { localText } from '@/lib/names'

/**
 * The codes no mark reaches, each with what it means for passing, the GPA and
 * the hours earned. The slot is the press that adds one.
 */
const KEY = 'pages.gradingSchemes'

defineProps({ codes: { type: Array, required: true } })
const { t } = useI18n()
</script>

<style scoped>
.codes {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
}

.codes__top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-3) var(--ot-s-5);
}

.codes__table {
  overflow: clip;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
}

.codes__table th {
  position: static;
  white-space: normal;
}

.is-code {
  inline-size: 12%;
}

.is-yes {
  inline-size: 18%;
}

td.is-yes {
  font-weight: 700;
  color: var(--ot-success);
}

td.is-no {
  font-weight: 400;
  color: var(--ot-text-faint);
}

@container register (max-width: 560px) {
  .codes__table :is(th, td) {
    padding-inline: var(--ot-s-2);
  }

  .is-yes {
    inline-size: 20%;
  }
}
</style>
