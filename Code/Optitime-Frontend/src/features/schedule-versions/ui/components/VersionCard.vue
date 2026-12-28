<template>
  <article
    class="vc"
    :class="[`is-${version.status}`, { 'is-force': version.in_force, 'is-picked': picked }]"
    :style="{ '--i': index }"
  >
    <span v-if="version.in_force" class="vc__ribbon">
      <i class="bi bi-broadcast-pin" aria-hidden="true"></i>
      {{ t(`${KEY}.inForce`) }}
    </span>

    <header class="vc__head">
      <span class="vc__badge" aria-hidden="true">
        <i :class="STATUS_ICONS[version.status] || 'bi bi-layers'"></i>
      </span>
      <div class="vc__titles">
        <h3 class="vc__name">
          <button type="button" class="vc__open" @click="$emit('open', version)">
            {{ versionLabel(version) }}
          </button>
          <span v-if="version.name" class="vc__no">#{{ version.version_no }}</span>
        </h3>
        <div class="vc__chips">
          <VersionStatus :status="version.status" small hint />
          <span class="vc__chip">
            <i :class="SOURCE_ICONS[version.source] || 'bi bi-layers'" aria-hidden="true"></i>
            {{ t(`${KEY}.sources.${version.source}`) }}
          </span>
        </div>
      </div>
      <label v-if="compareMode" class="vc__pick" :class="{ 'is-on': picked }">
        <input
          type="checkbox"
          :checked="picked"
          :aria-label="picked ? t(`${KEY}.card.picked`) : t(`${KEY}.card.pick`)"
          @change="$emit('pick', version)"
        />
        <i :class="picked ? 'bi bi-check2-square' : 'bi bi-square'" aria-hidden="true"></i>
      </label>
    </header>

    <ul class="vc__facts">
      <li>
        <i class="bi bi-calendar3" aria-hidden="true"></i>
        {{
          version.lectures_count
            ? t(countKey(`${KEY}.card.lectures`, version.lectures_count), {
                count: version.lectures_count,
              })
            : t(`${KEY}.card.lecturesZero`)
        }}
      </li>
      <li v-if="version.open_comments" class="is-warn">
        <i class="bi bi-chat-left-dots" aria-hidden="true"></i>
        {{
          t(countKey(`${KEY}.card.comments`, version.open_comments), {
            count: version.open_comments,
          })
        }}
      </li>
      <li v-if="version.check_ok === false && version.hard_conflicts_count" class="is-bad">
        <i class="bi bi-shield-exclamation" aria-hidden="true"></i>
        {{
          t(countKey(`${KEY}.card.conflicts`, version.hard_conflicts_count), {
            count: version.hard_conflicts_count,
          })
        }}
      </li>
      <li v-else-if="version.check_ok" class="is-good">
        <i class="bi bi-patch-check" aria-hidden="true"></i>
        {{ t(`${KEY}.card.checkOk`) }}
      </li>
    </ul>

    <p v-if="lastStep" class="vc__last">
      <span>{{ t(`${KEY}.people.${lastStep.key}`) }}</span>
      <template v-if="lastStep.name"> · {{ lastStep.name }}</template>
      · {{ lastStep.at }}
    </p>
    <p v-if="version.cloned_from" class="vc__from">
      <i class="bi bi-files" aria-hidden="true"></i>
      {{ t(`${KEY}.card.clonedFrom`, { name: versionLabel(version.cloned_from) }) }}
    </p>
    <p v-if="version.notes" class="vc__notes">{{ version.notes }}</p>

    <footer class="vc__foot">
      <AppButton icon="bi bi-layout-sidebar-inset-reverse" @click="$emit('open', version)">
        {{ t(`${KEY}.actions.details`) }}
      </AppButton>
      <AppButton
        v-if="boardRoute"
        icon="bi bi-calendar3-week"
        tag="RouterLink"
        :to="boardRoute"
        variant="quiet"
      >
        {{ t(`${KEY}.actions.openBoard`) }}
      </AppButton>
      <AppButton
        v-if="reviewRoute"
        icon="bi bi-clipboard-check"
        tag="RouterLink"
        :to="reviewRoute"
        variant="quiet"
      >
        {{ t(`${KEY}.actions.review`) }}
      </AppButton>
    </footer>
  </article>
</template>

<script setup>
/**
 * One version of a term's timetable on the versions page: its name and
 * number, status and how it was made, its lectures, open comments and last
 * check, the last step taken, and the ways into it — its details, the board
 * (to keep building it) and the approvals page (to decide on it).
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import {
  KEY,
  SOURCE_ICONS,
  STATUS_ICONS,
  versionLabel,
  versionPeople,
} from '@/features/schedule-versions/lib/versions'
import VersionStatus from '@/features/schedule-versions/ui/components/VersionStatus.vue'
import { countKey } from '@/lib/countKey'

const props = defineProps({
  version: { type: Object, required: true },
  index: { type: Number, default: 0 },
  compareMode: { type: Boolean, default: false },
  picked: { type: Boolean, default: false },
  /** The board can be opened on it: whoever builds timetables. */
  canBuild: { type: Boolean, default: false },
  /** The term the board builds: only its versions open there. */
  boardTermId: { type: String, default: '' },
  /** Whoever reviews timetables. */
  canReview: { type: Boolean, default: false },
})

defineEmits(['open', 'pick'])

const { t, locale } = useI18n()

const lastStep = computed(() => {
  const steps = versionPeople(props.version, locale.value)
  return steps.length ? steps[steps.length - 1] : null
})

const boardRoute = computed(() =>
  props.canBuild &&
  props.version.status !== 'archived' &&
  props.version.semester_id === props.boardTermId
    ? { name: 'coordinator-weekly-schedule', query: { version: props.version.id } }
    : null,
)

const reviewRoute = computed(() =>
  props.canReview && ['submitted', 'approved'].includes(props.version.status)
    ? { name: 'timetable-approvals', query: { version: props.version.id } }
    : null,
)
</script>

<style scoped>
.vc {
  position: relative;
  display: grid;
  align-content: start;
  gap: 10px;
  padding: 16px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  transition:
    transform var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
  animation: ot-settle 460ms var(--ot-ease-out) both;
  animation-delay: calc(var(--i) * 55ms);
}

.vc:hover {
  transform: translateY(-2px);
  box-shadow: var(--ot-shadow-md, var(--ot-shadow-sm));
}

.vc::before {
  content: '';
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: 4px;
  background: var(--vc-accent, var(--ot-border));
}

.vc.is-draft {
  --vc-accent: #6366f1;
}

.vc.is-submitted {
  --vc-accent: #f59e0b;
}

.vc.is-returned {
  --vc-accent: #e11d48;
}

.vc.is-approved {
  --vc-accent: #0d9488;
}

.vc.is-published {
  --vc-accent: #10b981;
}

.vc.is-archived {
  --vc-accent: #cbd5e1;
  background: var(--ot-surface-2);
}

.vc.is-force {
  border-color: color-mix(in srgb, #10b981 40%, transparent);
  background:
    radial-gradient(
      circle at 100% 0%,
      color-mix(in srgb, #10b981 9%, transparent),
      transparent 55%
    ),
    var(--ot-surface);
}

.vc.is-picked {
  border-color: #7c3aed;
  box-shadow:
    0 0 0 3px color-mix(in srgb, #7c3aed 18%, transparent),
    var(--ot-shadow-sm);
}

.vc__ribbon {
  position: absolute;
  inset-block-start: 12px;
  inset-inline-end: -1px;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 10px 3px 12px;
  border-radius: 999px 0 0 999px;
  background: linear-gradient(120deg, #34d399, #059669);
  color: #fff;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  box-shadow: 0 6px 14px -8px rgba(5, 150, 105, 0.9);
}

html[dir='rtl'] .vc__ribbon {
  padding: 3px 12px 3px 10px;
  border-radius: 0 999px 999px 0;
}

.vc__ribbon i {
  animation: beam 2.2s var(--ot-ease-in-out) infinite;
}

@keyframes beam {
  50% {
    opacity: 0.45;
  }
}

.vc__head {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding-inline-end: 0;
}

.vc.is-force .vc__head {
  padding-inline-end: 70px;
}

.vc__badge {
  flex: none;
  display: grid;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: 13px;
  background: color-mix(in srgb, var(--vc-accent) 14%, var(--ot-surface));
  color: color-mix(in srgb, var(--vc-accent) 80%, #0f172a);
  font-size: 18px;
}

.vc__titles {
  display: grid;
  gap: 6px;
  flex: 1;
  min-width: 0;
}

.vc__name {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-text);
}

.vc__open {
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  color: inherit;
  text-align: start;
  overflow-wrap: anywhere;
  cursor: pointer;
}

.vc__open:hover {
  color: #6d28d9;
}

.vc__open:focus-visible,
.vc__pick:focus-within {
  outline: none;
  box-shadow: var(--ot-ring);
  border-radius: 6px;
}

.vc__no {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.vc__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.vc__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 22px;
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.vc__pick {
  position: relative;
  flex: none;
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border: 1px solid var(--ot-border);
  border-radius: 10px;
  color: var(--ot-text-faint);
  font-size: 16px;
  cursor: pointer;
}

.vc__pick input {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
}

.vc__pick.is-on {
  border-color: #7c3aed;
  background: color-mix(in srgb, #7c3aed 10%, var(--ot-surface));
  color: #6d28d9;
}

.vc__facts {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 14px;
  margin: 0;
  padding: 0;
  list-style: none;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.vc__facts li {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.vc__facts .is-warn {
  color: #b45309;
}

.vc__facts .is-bad {
  color: #be123c;
}

.vc__facts .is-good {
  color: #047857;
}

.vc__last,
.vc__from {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.vc__last span {
  font-weight: 600;
  color: var(--ot-text-muted);
}

.vc__notes {
  display: -webkit-box;
  margin: 0;
  padding: 8px 10px;
  border-radius: 9px;
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
  overflow: hidden;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow-wrap: anywhere;
}

.vc__foot {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 2px;
}

.vc__foot :deep(.ot-btn) {
  height: 34px;
  font-size: var(--ot-t-xs);
}

@media (max-width: 420px) {
  .vc {
    padding: 14px;
  }

  .vc__foot :deep(.ot-btn) {
    flex: 1 1 auto;
  }
}

@media (prefers-reduced-motion: reduce) {
  .vc,
  .vc__ribbon i {
    animation: none;
  }

  .vc:hover {
    transform: none;
  }
}
</style>
