<template>
  <table class="ot-table ot-reg">
    <thead>
      <tr>
        <th scope="col" class="is-code">{{ t(`${KEY}.code`) }}</th>
        <th scope="col">{{ t(`${KEY}.name`) }}</th>
        <th scope="col" class="is-year is-num">{{ t(`${KEY}.year`) }}</th>
        <th scope="col" class="is-credits is-num">{{ t(`${KEY}.credits`) }}</th>
        <th scope="col" class="is-week" :title="t(`${KEY}.weekHint`)">
          {{ t(`${KEY}.week`) }}
          <i class="bi bi-info-circle" aria-hidden="true"></i>
        </th>
        <th scope="col" class="is-count is-num">{{ t(`${KEY}.sections`) }}</th>
        <th scope="col" class="is-count is-num">{{ t(`${KEY}.teachers`) }}</th>
        <th scope="col" class="is-offer">{{ t(`${KEY}.offered`) }}</th>
        <th scope="col" class="is-state">{{ t(`${KEY}.state`) }}</th>
      </tr>
    </thead>
    <tbody v-for="group in groups" :key="`${page}-${group.key}`">
      <tr class="ot-reg__group">
        <th colspan="9" scope="rowgroup" :style="{ '--tint': group.tint }">
          <span class="ot-reg__dot" aria-hidden="true"></span>
          <span class="ot-reg__heading">{{ group.title }}</span>
          <span v-if="group.sub" class="ot-reg__sub">{{ group.sub }}</span>
          <span class="ot-reg__tally">
            {{ counted(SHOWN, group.size) }} ·
            {{ t(`${GROUP}.offered`, { count: group.offered, total: group.size }) }}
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
            :aria-label="t(`${KEY}.open`, { course: `${view.code} ${view.name}` })"
          >
            {{ view.code }}
          </button>
        </td>
        <td>
          <span class="ot-reg__title">{{ view.name }}</span>
          <span v-if="view.altName" class="ot-reg__alt" :dir="locale === 'ar' ? 'ltr' : 'rtl'">
            {{ view.altName }}
          </span>
        </td>
        <td class="is-num">{{ view.level ?? t(`${KEY}.noYear`) }}</td>
        <td class="is-credits is-num">{{ view.creditHours }}</td>
        <td class="is-week">{{ week(view) }}</td>
        <td class="is-count is-num" :class="{ 'ot-lack': !view.sectionsCount }">
          {{ view.sectionsCount }}
        </td>
        <td
          class="is-count is-num"
          :class="{ 'ot-lack': view.sectionsCount && !view.teachersCount }"
        >
          {{ view.teachersCount }}
        </td>
        <td><OfferBadge :view="view" /></td>
        <td><ReadinessBadge :view="view" /></td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { useRegisterWords } from '@/features/courses/model/composables/useRegisterWords'
import OfferBadge from '@/features/courses/ui/components/register/OfferBadge.vue'
import ReadinessBadge from '@/features/courses/ui/components/register/ReadinessBadge.vue'

/**
 * The courses of one page of the register as a table: a row a course under
 * its department, its values said in words, its head held at the top while
 * the page scrolls. A row pressed opens the course's details beside it.
 */
const KEY = 'pages.coursesManagement.register.table'
const GROUP = 'pages.coursesManagement.register.group'
const SHOWN = 'pages.coursesManagement.register.bar.shown'

defineProps({
  /** @type {Array<{ key: string, title: string, sub: string, tint: string, size: number, offered: number, rows: Array<any> }>} */
  groups: { type: Array, required: true },
  openId: { type: String, default: '' },
  /** The page shown, so a new page's rows come in afresh. */
  page: { type: Number, default: 1 },
})
const emit = defineEmits(['open'])

const { t, locale } = useI18n()
const { week, counted } = useRegisterWords()
</script>

<style scoped>
.is-code {
  inline-size: 104px;
}

.is-year {
  inline-size: 64px;
}

.is-credits {
  inline-size: 84px;
}

.is-week {
  inline-size: 140px;
}

td.is-week {
  white-space: nowrap;
}

.is-count {
  inline-size: 76px;
}

.is-offer {
  inline-size: 176px;
}

.is-state {
  inline-size: 180px;
}

/* Narrower: what the details say anyway leaves the table. */
@container register (max-width: 1000px) {
  .is-credits,
  .is-week {
    display: none;
  }
}

@container register (max-width: 800px) {
  .is-count {
    display: none;
  }
}
</style>
