<template>
  <section class="ot-form__group">
    <header class="ot-form__head">
      <h3 class="ot-form__title">{{ t(`${KEY}.title`) }}</h3>
    </header>

    <p v-if="desk.reading.failed" class="ot-note is-danger" role="alert">
      <i class="bi bi-wifi-off" aria-hidden="true"></i>
      <span>{{ t(`${KEY}.failed`) }}</span>
      <AppButton class="ot-note__press" size="small" variant="quiet" @click="desk.readHistory()">
        {{ t('pages.organization.empty.retry') }}
      </AppButton>
    </p>
    <span v-else-if="desk.reading.loading && !entries.length" class="ot-skeleton"></span>
    <ul v-else-if="entries.length" class="ot-entries">
      <li v-for="(entry, index) in entries" :key="entry.id" :style="{ '--i': index }">
        <span class="ot-entry">
          <span class="ot-entry__words">
            <b>{{ entry.sentence }}</b>
            <small>{{ entry.when }}</small>
          </span>
        </span>
      </li>
    </ul>
    <p v-else class="ot-about__hint">{{ t(`${KEY}.none`) }}</p>
  </section>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { dateTime, longDate } from '@/lib/formats'
import { localName } from '@/lib/names'

/**
 * Who held the post before, newest first, as the trail keeps it: named,
 * replaced, renewed or removed, when, by whom, and until when.
 */
const KEY = 'pages.organization.details.history'

const props = defineProps({
  view: { type: Object, required: true },
  desk: { type: Object, required: true },
})

const { t } = useI18n()

function verbOf({ before, after }) {
  if (before && after) return before === after ? 'renewed' : 'replaced'
  return after ? 'named' : 'removed'
}

const entries = computed(() =>
  props.desk.history.value.map((entry) => ({
    id: entry.id,
    sentence: t(`${KEY}.${verbOf(entry)}.${props.view.kind}`, {
      before: entry.before,
      after: entry.after,
    }),
    when: [
      dateTime(entry.at),
      entry.actor && t(`${KEY}.by`, { name: localName(entry.actor) }),
      entry.ends_at && t(`${KEY}.until`, { date: longDate(entry.ends_at) }),
    ]
      .filter(Boolean)
      .join(' · '),
  })),
)
</script>
