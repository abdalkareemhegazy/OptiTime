<template>
  <table class="ot-table ot-reg">
    <thead>
      <tr>
        <th scope="col" class="is-code">{{ t(`${KEY}.facts.code`) }}</th>
        <th scope="col">{{ t(`${KEY}.facts.speciality`) }}</th>
        <th scope="col" class="is-teachers">{{ t(`${KEY}.facts.teachers`) }}</th>
        <th scope="col" class="is-where">{{ t(`${KEY}.facts.where`) }}</th>
        <th scope="col" class="is-sections">{{ t(`${KEY}.facts.sections`) }}</th>
        <th scope="col" class="is-state">{{ t(`${KEY}.facts.state`) }}</th>
      </tr>
    </thead>
    <tbody v-for="group in groups" :key="group.key">
      <tr class="ot-reg__group">
        <th colspan="6" scope="rowgroup" :style="{ '--tint': group.tint }">
          <span class="ot-reg__dot" aria-hidden="true"></span>
          <span class="ot-reg__heading">{{ t(`${KEY}.groups.${group.key}`) }}</span>
          <span class="ot-reg__tally">
            {{ counted(`${KEY}.shown`, group.size) }} ·
            {{ counted(`${KEY}.teachers`, group.teachers, { zero: true }) }}
          </span>
        </th>
      </tr>
      <tr
        v-for="(view, index) in group.rows"
        :key="view.id"
        class="ot-reg__row"
        :class="{ 'is-open': openId === view.id }"
        :data-row="view.id"
        :style="{ '--i': index }"
        @click="emit('open', view.id)"
      >
        <td>
          <button
            type="button"
            class="ot-code"
            dir="ltr"
            :aria-label="t(`${KEY}.openDetails`, { name: view.name })"
          >
            {{ view.code }}
          </button>
        </td>
        <td>
          <span class="ot-reg__title">{{ view.name }}</span>
          <span class="ot-reg__alt" :dir="locale === 'ar' ? 'ltr' : 'rtl'">{{ view.alt }}</span>
        </td>
        <td>
          {{ teachers(view) }}
          <span class="ot-reg__under" :class="{ 'ot-lack': view.teachers && !accountsOn(view) }">
            {{ accounts(view) }}
          </span>
        </td>
        <td class="is-where">
          {{ place(view) }}
          <span class="ot-reg__under">{{ others(view) }}</span>
        </td>
        <td class="is-sections">
          {{ sections(view) }}
          <span class="ot-reg__under">{{ lectures(view) }}</span>
        </td>
        <td><SpecialityBadge :state="view.state" /></td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
import { useSpecialityWords } from '@/features/specialities/model/composables/useSpecialityWords'
import SpecialityBadge from '@/features/specialities/ui/components/register/SpecialityBadge.vue'

/**
 * The specialities as a table: those offered to new teachers, then those
 * switched off, a row each with its values in words. A row pressed opens the
 * speciality beside the table.
 */
const KEY = 'pages.specialities'

defineProps({
  /** @type {Array<{ key: 'on'|'off', tint: string, size: number, rows: any[], teachers: number }>} */
  groups: { type: Array, required: true },
  openId: { type: String, default: '' },
})
const emit = defineEmits(['open'])

const { t, locale, counted, teachers, accounts, place, others, sections, lectures } =
  useSpecialityWords()
/** Some of its teachers can teach. */
const accountsOn = (view) => view.off < view.teachers
</script>

<style scoped>
.is-code {
  inline-size: 200px;
}

.is-teachers {
  inline-size: 170px;
}

.is-where {
  inline-size: 220px;
}

.is-sections {
  inline-size: 150px;
}

.is-state {
  inline-size: 170px;
}

/* Narrower: what the details say anyway leaves the table. */
@container register (max-width: 980px) {
  .is-where,
  .is-sections {
    display: none;
  }
}
</style>
