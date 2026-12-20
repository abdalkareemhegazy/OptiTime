<template>
  <section class="ot-form__group">
    <header class="ot-form__head">
      <h3 class="ot-form__title">{{ t(`${KEY}.pick.${view.kind}`) }}</h3>
      <p class="ot-form__hint">{{ t(`${KEY}.pickHint.${view.kind}`) }}</p>
    </header>

    <AppTextField
      icon="bi bi-search"
      :label="t(`${KEY}.find`)"
      :model-value="found.words"
      type="search"
      @update:model-value="desk.finder.find"
    />

    <!-- A dean or a head may act until a date -->
    <template v-if="desk.timed.value">
      <label class="ot-switch">
        <AppToggleSwitch :model-value="acting" @update:model-value="setActing" />
        <span>
          <b>{{ t(`${KEY}.acting`) }}</b>
          <small>{{ t(`${KEY}.actingHint`) }}</small>
        </span>
      </label>
      <AppTextField
        v-if="acting"
        :hint="desk.state.until ? '' : t(`${KEY}.untilFirst`)"
        icon="bi bi-calendar-event"
        :label="t(`${KEY}.until`)"
        :min="tomorrow"
        :model-value="desk.state.until"
        type="date"
        @update:model-value="desk.setUntil"
      />
    </template>

    <div v-if="found.rows.length" class="ot-list">
      <PersonLine
        v-for="person in found.rows"
        :key="person.id"
        :disabled="desk.state.busy || waiting"
        :meta="metaOf(person)"
        :person="person"
        press
        @click="desk.appoint(person)"
      >
        <span class="ot-link">
          {{ t(`${KEY}.${person.id === view.leader?.id ? 'renew' : 'choose'}`) }}
        </span>
      </PersonLine>
    </div>
    <p v-else-if="found.failed" class="ot-note is-danger" role="alert">
      <i class="bi bi-wifi-off" aria-hidden="true"></i>{{ t(`${KEY}.findFailed`) }}
    </p>
    <p v-else-if="found.asked && !found.searching" class="ot-about__hint">
      {{ t(`${KEY}.noneFound`) }}
    </p>

    <p v-if="desk.state.error" class="ot-note is-danger" role="alert">
      <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>{{ desk.state.error }}
    </p>
    <div class="ot-presses">
      <AppButton :disabled="desk.state.busy" variant="quiet" @click="desk.stopPicking()">
        {{ t('common.actions.cancel') }}
      </AppButton>
    </div>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import PersonLine from '@/features/organization/ui/components/details/PersonLine.vue'
import { addDays, toYmd } from '@/lib/clock'
import { localName } from '@/lib/names'

/**
 * Choosing who leads it: the staff who could, its own people first, each
 * saying what they lead already; a dean or a head standing, or acting until a
 * date chosen first. The one leading now is chosen again to change the term.
 */
const KEY = 'pages.organization.details.leader'

const props = defineProps({
  view: { type: Object, required: true },
  desk: { type: Object, required: true },
})

const { t } = useI18n()
const { found } = props.desk.finder

const tomorrow = addDays(toYmd(), 1)
const acting = ref(Boolean(props.desk.state.until))
/** Acting, with no date yet: nobody is chosen until it is. */
const waiting = computed(() => acting.value && !props.desk.state.until)

function setActing(on) {
  acting.value = on
  if (!on) props.desk.setUntil('')
}

/** Their role and place, and what they lead already, so a second post is chosen knowingly. */
const metaOf = (person) =>
  [
    localName(person.role),
    localName(person.unit || person.department),
    ...(person.leads ?? []).map((post) =>
      t(`${KEY}.leads.${post.kind}`, { name: localName(post) }),
    ),
  ]
    .filter(Boolean)
    .join(' · ')
</script>
