<template>
  <AppSidePanel
    :open="ed.state.open"
    wide
    icon="bi bi-journal-text"
    :eyebrow="t(`${KEY}.eyebrow`)"
    :title="ed.state.name || ed.state.code"
    :close-label="t(`${KEY}.close`)"
    @close="ed.requestClose()"
  >
    <template #chips>
      <span v-if="ed.state.code" class="re__chip" dir="ltr">{{ ed.state.code }}</span>
      <span class="re__chip">
        {{
          t(countKey(`${KEY}.topicsCount`, ed.summary.topics, { zero: true }), {
            count: ed.summary.topics,
          })
        }}
      </span>
      <span class="re__chip">
        {{
          t(`${KEY}.weeksCovered`, {
            count: ed.summary.weeks - ed.summary.beyond,
            total: ed.state.guide,
          })
        }}
      </span>
      <span v-if="ed.summary.topics && ed.summary.empty" class="ot-badge is-warning">
        {{ t(`${KEY}.emptyWeeks`, { count: ed.summary.empty }) }}
      </span>
      <span v-if="ed.summary.beyond" class="ot-badge is-warning">
        {{ t(`${KEY}.beyondWeeks`, { count: ed.summary.beyond }) }}
      </span>
      <span v-if="labOnly" class="re__chip">{{ t(`${KEY}.labOnly`) }}</span>
    </template>

    <template #tools>
      <div class="syl__tools">
        <AppTabs
          v-if="ed.shownParts.length > 1"
          :label="t(`${KEY}.partsLabel`)"
          :model-value="ed.state.part"
          :tabs="partTabs"
          @update:model-value="ed.setPart($event)"
        />
        <WeekStrip v-if="!ed.state.loading && !ed.state.loadError" :weeks="ed.weeks" @go="goTo" />
      </div>
    </template>

    <div class="syl">
      <div v-if="ed.state.loading" class="syl__wait" aria-busy="true">
        <span v-for="n in 4" :key="n" class="ot-skeleton"></span>
      </div>
      <div v-else-if="ed.state.loadError" class="ot-empty is-error">
        <span class="ot-empty__seal"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
        <p class="ot-empty__text">{{ t(`${KEY}.loadFailed`) }}</p>
        <AppButton icon="bi bi-arrow-clockwise" @click="ed.load()">{{
          t(`${KEY}.retry`)
        }}</AppButton>
      </div>

      <template v-else>
        <SyllabusTools v-if="!ed.readOnly" :ed="ed" />

        <p v-if="ed.untaught" class="ot-note is-warning syl__note" role="note">
          <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
          <span>{{ t(`${KEY}.untaught.${ed.state.part}`) }}</span>
          <button
            v-if="!ed.readOnly && ed.state.parts.length"
            type="button"
            class="ot-link"
            @click="ed.movePartTo(ed.state.parts[0])"
          >
            {{ t(`${KEY}.untaught.move.${ed.state.parts[0]}`) }}
          </button>
        </p>
        <p v-if="!ed.summary.topics" class="ot-note syl__note">
          <i class="bi bi-journal-plus" aria-hidden="true"></i>
          {{ t(`${KEY}.${ed.readOnly ? 'emptyView' : 'empty'}`) }}
        </p>

        <SyllabusWeek
          v-for="week in ed.weeks"
          :key="`${ed.state.part}-${week.week}`"
          :ed="ed"
          :guide="ed.state.guide"
          :week="week"
          :weeks="moveWeeks"
        />

        <AppButton
          v-if="!ed.readOnly && ed.weeks.length < ed.maxWeek"
          class="syl__more"
          icon="bi bi-calendar-plus"
          variant="quiet"
          @click="ed.addWeek()"
        >
          {{ t(`${KEY}.addWeek`) }}
        </AppButton>
        <p v-if="ed.full" class="ot-note syl__note">
          {{ t(`${KEY}.full`, { max: ed.maxTopics }) }}
        </p>
      </template>
    </div>

    <template #foot>
      <AppPanelFoot
        :asking="ed.state.confirmingDiscard"
        :discard-label="t(`${KEY}.discard`)"
        :error="ed.state.serverError"
        :keep-label="t(`${KEY}.keepEditing`)"
        :question="t(`${KEY}.discardQuestion`)"
        :unsaved="ed.dirty ? t(`${KEY}.unsaved`) : ''"
        @discard="ed.discard()"
        @keep="ed.keepEditing()"
      >
        <template #status>
          <template v-if="ed.readOnly">{{ t(`${KEY}.viewOnly`) }}</template>
        </template>
        <AppButton variant="quiet" @click="ed.requestClose()">
          {{ t(`${KEY}.${ed.readOnly ? 'close' : 'cancel'}`) }}
        </AppButton>
        <AppButton
          v-if="!ed.readOnly"
          :disabled="ed.state.loading || ed.state.loadError"
          icon="bi bi-check2"
          :loading="ed.state.saving"
          variant="primary"
          @click="ed.save()"
        >
          {{ t(`${KEY}.save`) }}
        </AppButton>
      </AppPanelFoot>
    </template>
  </AppSidePanel>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppPanelFoot from '@/components/common/AppPanelFoot.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import AppTabs from '@/components/common/AppTabs.vue'
import SyllabusTools from '@/features/courses/ui/components/syllabus/SyllabusTools.vue'
import SyllabusWeek from '@/features/courses/ui/components/syllabus/SyllabusWeek.vue'
import WeekStrip from '@/features/courses/ui/components/syllabus/WeekStrip.vue'
import { countKey } from '@/lib/countKey'

/**
 * A course's syllabus, week by week: the term's weeks in a strip to go to,
 * the lectures' part and the lab's as tabs, and each week's topics in the
 * order taught, written one by one, pasted as a list or copied from another
 * course, and saved whole. Those who may only read it read it here.
 */
const KEY = 'pages.coursesManagement.syllabus'

const props = defineProps({
  /** The reactive object useSyllabusEditor returns. */
  ed: { type: Object, required: true },
})

const { t } = useI18n()

const labOnly = computed(() => props.ed.shownParts.length === 1 && props.ed.shownParts[0] === 'lab')
const partTabs = computed(() =>
  props.ed.shownParts.map((part) => ({
    key: part,
    label: t(`${KEY}.parts.${part}`),
    count: props.ed.counts[part] || 0,
  })),
)
/** The weeks a topic may move to: those shown, and one more. */
const moveWeeks = computed(() => Math.min(props.ed.maxWeek, props.ed.weeks.length + 1))

function goTo(week) {
  document
    .querySelector(`.syl [data-week="${week}"]`)
    ?.scrollIntoView({ block: 'start', behavior: 'smooth' })
}
</script>

<style scoped>
.syl {
  container: syllabus / inline-size;
  display: grid;
  gap: var(--ot-s-3);
}

.syl__tools {
  display: grid;
  gap: var(--ot-s-3);
}

.syl__wait {
  display: grid;
  gap: var(--ot-s-3);
}

.syl__wait > .ot-skeleton {
  --h: var(--ot-s-16);

  border-radius: var(--ot-r-lg);
}

.syl__note {
  margin: 0;
}

.syl__note .ot-link {
  margin-inline-start: var(--ot-s-2);
  font-weight: 600;
}

.syl__more {
  justify-self: start;
}
</style>
