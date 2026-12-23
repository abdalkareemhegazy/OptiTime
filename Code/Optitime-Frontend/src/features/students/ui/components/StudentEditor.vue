<template>
  <Teleport to="body">
    <transition name="drawer" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div
        v-if="editor.open"
        class="se"
        @keydown.esc.stop="editor.requestClose()"
        @keydown.tab="trapTab"
      >
        <div class="se__scrim" aria-hidden="true" @click="editor.requestClose()"></div>

        <aside
          ref="panelEl"
          class="se__panel"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          tabindex="-1"
        >
          <header class="se__head">
            <span class="se__cover" aria-hidden="true">
              <span class="se__orb"></span>
              <span class="se__mesh"></span>
            </span>

            <div class="se__head-row">
              <UserAvatar
                :active="editor.draft.is_active"
                :avatar="editor.view?.avatar"
                color="#d97706"
                :initials="initials"
                size="lg"
              />
              <div class="se__titles">
                <p class="se__eyebrow">{{ t(`${KEY}.titles.${editor.mode}`) }}</p>
                <h2 :id="titleId" class="se__title">{{ previewName }}</h2>
                <div class="se__chips">
                  <span v-if="editor.draft.university_number" class="se__chip" dir="ltr">{{
                    editor.draft.university_number
                  }}</span>
                  <span v-if="editor.draft.email" class="se__chip" dir="ltr">{{
                    editor.draft.email
                  }}</span>
                  <span v-if="editor.readOnly" class="se__chip se__chip--view">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnly`) }}
                  </span>
                </div>
              </div>
              <button
                type="button"
                class="se__close"
                :aria-label="t(`${KEY}.close`)"
                @click="editor.requestClose()"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>

            <!-- The panel's three parts -->
            <div
              ref="tabsEl"
              class="se__tabs"
              role="tablist"
              :aria-label="t(`${KEY}.tabs.label`)"
              @keydown="onTabKey"
            >
              <button
                v-for="item in editor.tabs"
                :id="`${uid}-tab-${item.id}`"
                :key="item.id"
                type="button"
                class="se__tab"
                role="tab"
                :class="{ 'is-on': editor.tab === item.id }"
                :aria-controls="`${uid}-panel`"
                :aria-selected="editor.tab === item.id ? 'true' : 'false'"
                :tabindex="editor.tab === item.id ? 0 : -1"
                @click="editor.setTab(item.id)"
              >
                <i :class="item.icon" aria-hidden="true"></i>
                <span class="se__tab-long">{{ t(`${KEY}.tabs.${item.id}`) }}</span>
                <span class="se__tab-short" aria-hidden="true">{{
                  t(`${KEY}.tabs.short.${item.id}`)
                }}</span>
                <span
                  v-if="item.problem"
                  class="se__flag is-problem"
                  role="img"
                  :aria-label="t(`${KEY}.tabs.problem`)"
                ></span>
                <span
                  v-else-if="item.dirty"
                  class="se__flag"
                  role="img"
                  :aria-label="t(`${KEY}.tabs.changed`)"
                ></span>
              </button>
            </div>
          </header>

          <div
            :id="`${uid}-panel`"
            ref="bodyEl"
            class="se__body"
            role="tabpanel"
            :aria-labelledby="`${uid}-tab-${editor.tab}`"
          >
            <transition name="pane" mode="out-in">
              <div v-if="editor.tab === 'study'" key="study">
                <!-- Where they stand in the degree: the reason the numbers below matter -->
                <section v-if="editor.view" class="se__section se__section--first">
                  <div class="se__sec-head">
                    <h3 class="se__sec-title">{{ t(`${KEY}.sections.standing`) }}</h3>
                    <p class="se__sec-hint">{{ t(`${KEY}.sections.standingHint`) }}</p>
                  </div>

                  <div class="se__standing">
                    <ProgressRing
                      :completed-hours="Number(editor.draft.completed_hours) || 0"
                      :graduation-hours="editor.programme.graduationHours"
                      :ratio="editor.progress?.ratio ?? 0"
                      size="lg"
                    />
                    <dl class="se__facts">
                      <div>
                        <dt>{{ t(`${KEY}.facts.remaining`) }}</dt>
                        <dd>
                          {{
                            editor.progress
                              ? t(`${PAGE}.row.remaining`, { count: editor.progress.remaining })
                              : t(`${PAGE}.row.noTarget`)
                          }}
                        </dd>
                      </div>
                      <div>
                        <dt>{{ t(`${KEY}.facts.seats`) }}</dt>
                        <dd>{{ editor.view.sessions }}</dd>
                      </div>
                      <div>
                        <dt>{{ t(`${KEY}.facts.courses`) }}</dt>
                        <dd>{{ editor.view.courses }}</dd>
                      </div>
                      <div>
                        <dt>{{ t(`${KEY}.facts.graded`) }}</dt>
                        <dd>{{ editor.view.graded }}</dd>
                      </div>
                    </dl>
                  </div>
                </section>

                <!-- Identity -->
                <section class="se__section" :class="{ 'se__section--first': !editor.view }">
                  <div class="se__sec-head">
                    <h3 class="se__sec-title">{{ t(`${KEY}.sections.identity`) }}</h3>
                    <p class="se__sec-hint">{{ t(`${KEY}.sections.identityHint`) }}</p>
                  </div>

                  <div class="se__grid">
                    <div class="field field--full">
                      <label class="field__label" :for="`${uid}-name`">{{
                        t(`${KEY}.fields.name`)
                      }}</label>
                      <SettingsInput
                        :disabled="editor.readOnly"
                        icon="bi bi-mortarboard"
                        :input-id="`${uid}-name`"
                        :invalid="Boolean(editor.errors.name)"
                        :model-value="editor.draft.name"
                        :placeholder="t(`${KEY}.fields.namePlaceholder`)"
                        @update:model-value="editor.setField('name', $event)"
                      />
                      <p v-if="editor.errors.name" class="field__error">{{ editor.errors.name }}</p>
                    </div>

                    <div class="field field--full">
                      <label class="field__label" :for="`${uid}-name-en`">{{
                        t(`${KEY}.fields.nameEn`)
                      }}</label>
                      <SettingsInput
                        :disabled="editor.readOnly"
                        icon="bi bi-translate"
                        :input-id="`${uid}-name-en`"
                        :model-value="editor.draft.name_en"
                        :placeholder="t(`${KEY}.fields.nameEnPlaceholder`)"
                        @update:model-value="editor.setField('name_en', $event)"
                      />
                      <p class="field__hint">{{ t(`${KEY}.fields.nameEnHint`) }}</p>
                    </div>

                    <div class="field">
                      <label class="field__label" :for="`${uid}-email`">{{
                        t(`${KEY}.fields.email`)
                      }}</label>
                      <SettingsInput
                        :disabled="editor.readOnly"
                        icon="bi bi-envelope"
                        :input-id="`${uid}-email`"
                        :invalid="Boolean(editor.errors.email)"
                        :model-value="editor.draft.email"
                        placeholder="name@optitime.local"
                        type="email"
                        @update:model-value="editor.setField('email', $event)"
                      />
                      <p v-if="editor.errors.email" class="field__error">
                        {{ editor.errors.email }}
                      </p>
                    </div>

                    <div class="field">
                      <label class="field__label" :for="`${uid}-phone`">{{
                        t(`${KEY}.fields.phone`)
                      }}</label>
                      <SettingsInput
                        :disabled="editor.readOnly"
                        icon="bi bi-phone"
                        :input-id="`${uid}-phone`"
                        :invalid="Boolean(editor.errors.phone)"
                        :model-value="editor.draft.phone"
                        placeholder="09XX XXX XXX"
                        type="tel"
                        @update:model-value="editor.setField('phone', $event)"
                      />
                      <p v-if="editor.errors.phone" class="field__error">
                        {{ editor.errors.phone }}
                      </p>
                    </div>

                    <div class="field field--full">
                      <label class="field__label" :for="`${uid}-number`">{{
                        t(`${KEY}.fields.universityNumber`)
                      }}</label>
                      <SettingsInput
                        :disabled="editor.readOnly"
                        icon="bi bi-upc-scan"
                        :input-id="`${uid}-number`"
                        :invalid="Boolean(editor.errors.university_number)"
                        :model-value="editor.draft.university_number"
                        :placeholder="t(`${KEY}.fields.numberPlaceholder`)"
                        @update:model-value="editor.setField('university_number', $event)"
                      />
                      <p v-if="editor.errors.university_number" class="field__error">
                        {{ editor.errors.university_number }}
                      </p>
                      <p v-else class="field__hint">
                        {{
                          editor.mode === 'create'
                            ? t(`${KEY}.fields.numberHintNew`)
                            : t(`${KEY}.fields.numberHintEdit`)
                        }}
                      </p>
                    </div>
                  </div>
                </section>

                <!-- Programme -->
                <section class="se__section">
                  <div class="se__sec-head">
                    <h3 class="se__sec-title">{{ t(`${KEY}.sections.programme`) }}</h3>
                    <p class="se__sec-hint">{{ t(`${KEY}.sections.programmeHint`) }}</p>
                  </div>

                  <div class="se__grid">
                    <div class="field">
                      <label class="field__label" :for="`${uid}-faculty`">{{
                        t(`${KEY}.fields.faculty`)
                      }}</label>
                      <div class="select">
                        <i class="bi bi-bank select__icon" aria-hidden="true"></i>
                        <select
                          :id="`${uid}-faculty`"
                          class="select__field"
                          :disabled="editor.readOnly"
                          :value="editor.draft.faculty_id"
                          @change="editor.setField('faculty_id', $event.target.value)"
                        >
                          <option value="">{{ t(`${KEY}.fields.none`) }}</option>
                          <option
                            v-for="faculty in faculties"
                            :key="faculty.id"
                            :value="faculty.id"
                          >
                            {{ localName(faculty) }}
                          </option>
                        </select>
                        <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
                      </div>
                      <p v-if="programmeHint && !editor.programsKnown" class="field__hint">
                        {{ programmeHint }}
                      </p>
                    </div>

                    <div class="field">
                      <label class="field__label" :for="`${uid}-department`">{{
                        t(`${KEY}.fields.department`)
                      }}</label>
                      <div
                        class="select"
                        :class="{ 'is-invalid': Boolean(editor.errors.department_id) }"
                      >
                        <i class="bi bi-diagram-3 select__icon" aria-hidden="true"></i>
                        <select
                          :id="`${uid}-department`"
                          class="select__field"
                          :disabled="editor.readOnly"
                          :value="editor.draft.department_id"
                          @change="editor.setField('department_id', $event.target.value)"
                        >
                          <option value="">{{ t(`${KEY}.fields.none`) }}</option>
                          <GroupedOptions :groups="departmentGroups" />
                        </select>
                        <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
                      </div>
                      <p v-if="editor.errors.department_id" class="field__error">
                        {{ editor.errors.department_id }}
                      </p>
                    </div>

                    <!-- The programme, among the department's -->
                    <div v-if="editor.programsKnown" class="field field--full">
                      <label class="field__label" :for="`${uid}-program`">{{
                        t(`${KEY}.fields.program`)
                      }}</label>
                      <div
                        class="select"
                        :class="{ 'is-invalid': Boolean(editor.errors.program_id) }"
                      >
                        <i class="bi bi-mortarboard select__icon" aria-hidden="true"></i>
                        <select
                          :id="`${uid}-program`"
                          class="select__field"
                          :disabled="editor.readOnly || !editor.draft.department_id"
                          :value="editor.draft.program_id"
                          @change="editor.setField('program_id', $event.target.value)"
                        >
                          <option value="">{{ programPlaceholder }}</option>
                          <option
                            v-for="program in editor.programOptions"
                            :key="program.id"
                            :value="program.id"
                          >
                            {{ programLabel(program) }}
                          </option>
                        </select>
                        <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
                      </div>
                      <p v-if="editor.errors.program_id" class="field__error">
                        {{ editor.errors.program_id }}
                      </p>
                      <p v-else-if="programmeHint" class="field__hint">{{ programmeHint }}</p>
                    </div>

                    <div class="field">
                      <label class="field__label" :for="`${uid}-year`">{{
                        t(`${KEY}.fields.yearLevel`)
                      }}</label>
                      <SettingsInput
                        :disabled="editor.readOnly"
                        icon="bi bi-layers"
                        :input-id="`${uid}-year`"
                        :invalid="Boolean(editor.errors.year_level)"
                        :model-value="String(editor.draft.year_level ?? '')"
                        type="number"
                        @update:model-value="editor.setField('year_level', $event)"
                      />
                      <p v-if="editor.errors.year_level" class="field__error">
                        {{ editor.errors.year_level }}
                      </p>
                      <p
                        v-else-if="
                          editor.suggestedYear &&
                          editor.suggestedYear !== Number(editor.draft.year_level)
                        "
                        class="field__hint"
                      >
                        {{ t(`${KEY}.fields.yearFromHours`, { n: editor.suggestedYear }) }}
                        <button
                          v-if="!editor.readOnly"
                          type="button"
                          class="linkish"
                          @click="editor.applySuggestedYear()"
                        >
                          {{ t(`${KEY}.fields.useYear`) }}
                        </button>
                      </p>
                    </div>

                    <div class="field">
                      <label class="field__label" :for="`${uid}-hours`">{{
                        t(`${KEY}.fields.completedHours`)
                      }}</label>
                      <SettingsInput
                        :disabled="editor.readOnly"
                        icon="bi bi-clock-history"
                        :input-id="`${uid}-hours`"
                        :invalid="Boolean(editor.errors.completed_hours)"
                        :model-value="String(editor.draft.completed_hours ?? '')"
                        type="number"
                        @update:model-value="editor.setField('completed_hours', $event)"
                      />
                      <p v-if="editor.errors.completed_hours" class="field__error">
                        {{ editor.errors.completed_hours }}
                      </p>
                      <p v-else-if="editor.progress" class="field__hint">
                        {{
                          t(`${KEY}.fields.hoursProgress`, {
                            percent: editor.progress.percent,
                            total: editor.progress.target,
                          })
                        }}
                      </p>
                    </div>

                    <div class="field field--full">
                      <span class="field__label">{{ t(`${KEY}.fields.studyStatus`) }}</span>
                      <div
                        class="statuses"
                        role="radiogroup"
                        :aria-label="t(`${KEY}.fields.studyStatus`)"
                      >
                        <button
                          v-for="option in STUDY_STATUSES"
                          :key="option"
                          type="button"
                          class="statuses__item"
                          :class="[
                            `is-${option}`,
                            { 'is-on': editor.draft.study_status === option },
                          ]"
                          role="radio"
                          :aria-checked="editor.draft.study_status === option ? 'true' : 'false'"
                          :disabled="editor.readOnly"
                          @click="editor.setField('study_status', option)"
                        >
                          <i :class="STATUS_ICONS[option]" aria-hidden="true"></i>
                          <span class="statuses__label">{{
                            t(`${PAGE}.studyStatus.${option}`)
                          }}</span>
                          <small>{{ t(`${KEY}.studyStatusHint.${option}`) }}</small>
                        </button>
                      </div>
                      <p v-if="editor.errors.study_status" class="field__error">
                        {{ editor.errors.study_status }}
                      </p>
                    </div>
                  </div>

                  <p
                    v-for="notice in editor.notices"
                    :key="notice.key"
                    class="se__warn"
                    :class="{ 'se__warn--info': notice.key === 'finished' }"
                  >
                    <i
                      :class="
                        notice.key === 'finished'
                          ? 'bi bi-patch-check-fill'
                          : 'bi bi-exclamation-triangle-fill'
                      "
                      aria-hidden="true"
                    ></i>
                    {{ t(`${KEY}.notices.${notice.key}`, noticeValues(notice)) }}
                  </p>
                </section>

                <!-- Password -->
                <section class="se__section">
                  <div class="se__sec-head">
                    <h3 class="se__sec-title">{{ t(`${KEY}.sections.password`) }}</h3>
                    <p class="se__sec-hint">
                      {{
                        editor.mode === 'create'
                          ? t(`${KEY}.sections.passwordHintNew`)
                          : t(`${KEY}.sections.passwordHintEdit`)
                      }}
                    </p>
                  </div>

                  <div class="field">
                    <label class="field__label" :for="`${uid}-password`">
                      {{
                        editor.mode === 'create'
                          ? t(`${KEY}.fields.password`)
                          : t(`${KEY}.fields.newPassword`)
                      }}
                    </label>
                    <div class="pw">
                      <SettingsInput
                        class="pw__field"
                        :disabled="editor.readOnly"
                        icon="bi bi-key"
                        :input-id="`${uid}-password`"
                        :invalid="Boolean(editor.errors.password)"
                        :model-value="editor.draft.password"
                        :placeholder="
                          editor.mode === 'create'
                            ? t(`${KEY}.fields.passwordPlaceholder`)
                            : t(`${KEY}.fields.keepPassword`)
                        "
                        :type="editor.passwordShown ? 'text' : 'password'"
                        @update:model-value="editor.setField('password', $event)"
                      />
                      <button
                        type="button"
                        class="pw__tool"
                        :aria-label="
                          editor.passwordShown ? t(`${KEY}.fields.hide`) : t(`${KEY}.fields.show`)
                        "
                        :title="
                          editor.passwordShown ? t(`${KEY}.fields.hide`) : t(`${KEY}.fields.show`)
                        "
                        :disabled="!editor.draft.password"
                        @click="editor.toggleReveal()"
                      >
                        <i
                          :class="editor.passwordShown ? 'bi bi-eye-slash' : 'bi bi-eye'"
                          aria-hidden="true"
                        ></i>
                      </button>
                    </div>
                    <p v-if="editor.errors.password" class="field__error">
                      {{ editor.errors.password }}
                    </p>
                    <PasswordRules v-if="editor.draft.password" :value="editor.draft.password" />
                  </div>
                </section>

                <!-- Account -->
                <section class="se__section">
                  <div class="se__sec-head">
                    <h3 class="se__sec-title">{{ t(`${KEY}.sections.account`) }}</h3>
                    <p class="se__sec-hint">{{ t(`${KEY}.sections.accountHint`) }}</p>
                  </div>

                  <div class="field field--switch">
                    <div class="field__switch-text">
                      <span class="field__label">{{ t(`${KEY}.fields.active`) }}</span>
                      <p class="field__hint">{{ t(`${KEY}.fields.activeHint`) }}</p>
                    </div>
                    <SettingsSwitch
                      :disabled="editor.readOnly"
                      :label="t(`${KEY}.fields.active`)"
                      :model-value="editor.draft.is_active"
                      @update:model-value="editor.setField('is_active', $event)"
                    />
                  </div>
                </section>
              </div>

              <!-- The person, and the certificate -->
              <div v-else :key="editor.tab">
                <div v-if="editor.detailsLoading" class="se__wait" aria-busy="true">
                  <span v-for="n in 4" :key="n" class="se__wait-block" :style="{ '--i': n }"></span>
                </div>
                <div v-else-if="editor.detailsFailed" class="se__state" role="alert">
                  <span class="se__state-icon" aria-hidden="true"
                    ><i class="bi bi-wifi-off"></i
                  ></span>
                  <p class="se__state-text">{{ t(`${KEY}.details.loadFailed`) }}</p>
                  <AppButton icon="bi bi-arrow-clockwise" @click="editor.retryDetails()">
                    {{ t(`${KEY}.details.retry`) }}
                  </AppButton>
                </div>
                <StudentPersonalTab
                  v-else-if="editor.tab === 'personal'"
                  :editor="editor"
                  :uid="uid"
                />
                <StudentCertificateTab v-else :editor="editor" :uid="uid" />
              </div>
            </transition>
          </div>

          <footer class="se__foot">
            <transition name="foot" mode="out-in">
              <div
                v-if="editor.confirmingDiscard"
                key="discard"
                class="se__foot-row se__foot-row--warn"
              >
                <p class="se__status">
                  <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                  {{ t(`${KEY}.discardText`) }}
                </p>
                <div class="se__foot-actions">
                  <AppButton variant="quiet" @click="editor.keepEditing()">
                    {{ t(`${KEY}.keepEditing`) }}
                  </AppButton>
                  <AppButton
                    icon="bi bi-arrow-counterclockwise"
                    variant="danger"
                    @click="editor.discard()"
                  >
                    {{ t(`${KEY}.discard`) }}
                  </AppButton>
                </div>
              </div>

              <div v-else key="main" class="se__foot-row">
                <p class="se__status" role="status" aria-live="polite">
                  <template v-if="editor.serverError">
                    <span class="se__error">
                      <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                      {{ editor.serverError }}
                    </span>
                  </template>
                  <template v-else-if="editor.readOnly">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnlyHint`) }}
                  </template>
                  <template v-else-if="editor.dirty">
                    <span class="se__dot" aria-hidden="true"></span>
                    {{ t(`${KEY}.unsaved`) }}
                  </template>
                  <template v-else-if="editor.mode === 'edit'">{{
                    t(`${KEY}.noChanges`)
                  }}</template>
                </p>

                <div class="se__foot-actions">
                  <AppButton variant="quiet" @click="editor.requestClose()">
                    {{ editor.readOnly ? t(`${KEY}.close`) : t(`${KEY}.cancel`) }}
                  </AppButton>
                  <AppButton
                    v-if="!editor.readOnly"
                    icon="bi bi-check2"
                    :loading="editor.saving"
                    variant="primary"
                    @click="editor.save()"
                  >
                    {{ saveLabel }}
                  </AppButton>
                </div>
              </div>
            </transition>
          </footer>
        </aside>
      </div>
    </transition>
  </Teleport>
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { useOptionGroups } from '@/lib/useOptionGroups'
import { STUDY_STATUSES } from '@/features/students/lib/studentDirectory'
import ProgressRing from '@/features/students/ui/components/ProgressRing.vue'
import StudentCertificateTab from '@/features/students/ui/components/StudentCertificateTab.vue'
import StudentPersonalTab from '@/features/students/ui/components/StudentPersonalTab.vue'
import PasswordRules from '@/features/account/ui/components/PasswordRules.vue'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'
import SettingsSwitch from '@/features/user-settings/ui/components/SettingsSwitch.vue'
import UserAvatar from '@/features/users/ui/components/UserAvatar.vue'
import { usePanelFocus } from '@/lib/usePanelFocus'
import { initialsOf, localName } from '@/lib/names'

const PAGE = 'pages.studentsManagement'
const KEY = 'pages.studentsManagement.editor'

const STATUS_ICONS = {
  regular: 'bi bi-check2-circle',
  suspended: 'bi bi-pause-circle',
  graduated: 'bi bi-mortarboard-fill',
}

const props = defineProps({
  /** The reactive object returned by useStudentEditor. */
  editor: { type: Object, required: true },
  faculties: { type: Array, default: () => [] },
})

const { t } = useI18n()
const uid = `se-${Math.random().toString(36).slice(2, 8)}`
const titleId = `${uid}-title`
const panelEl = ref(null)
const tabsEl = ref(null)
const bodyEl = ref(null)

// Each part opens at its top.
watch(
  () => props.editor.tab,
  () => {
    if (bodyEl.value) bodyEl.value.scrollTop = 0
  },
)

/** Arrow keys move between the tabs the way they read; Home and End go to either end. */
async function onTabKey(event) {
  const ids = props.editor.tabs.map((item) => item.id)
  const at = ids.indexOf(props.editor.tab)
  const rtl = getComputedStyle(tabsEl.value).direction === 'rtl'
  let next = null
  if (event.key === (rtl ? 'ArrowLeft' : 'ArrowRight')) next = (at + 1) % ids.length
  else if (event.key === (rtl ? 'ArrowRight' : 'ArrowLeft'))
    next = (at - 1 + ids.length) % ids.length
  else if (event.key === 'Home') next = 0
  else if (event.key === 'End') next = ids.length - 1
  if (next === null) return
  event.preventDefault()
  props.editor.setTab(ids[next])
  await nextTick()
  tabsEl.value?.querySelectorAll('[role="tab"]')[next]?.focus()
}

/** The departments under their college, as every department list shows them. */
const { groupChoices } = useOptionGroups()
const departmentGroups = computed(() =>
  groupChoices(props.editor.departmentOptions, {
    value: (option) => option.id,
    label: (option) => localName(option.entity),
    heading: (option) => localName(option.faculty),
  }),
)

const previewName = computed(() => props.editor.draft.name.trim() || t(`${KEY}.untitled`))
const initials = computed(() => initialsOf(previewName.value))

/** What the chosen faculty expects of a degree, said once under the field. */
const programmeHint = computed(() => {
  const { graduationHours, years } = props.editor.programme
  if (!graduationHours && !years) return ''
  if (graduationHours && years)
    return t(`${KEY}.fields.programmeBoth`, { hours: graduationHours, years })
  if (graduationHours) return t(`${KEY}.fields.programmeHours`, { hours: graduationHours })
  return t(`${KEY}.fields.programmeYears`, { years })
})

const programPlaceholder = computed(() => {
  if (!props.editor.draft.department_id) return t(`${KEY}.fields.programPickDepartment`)
  return props.editor.programOptions.length
    ? t(`${KEY}.fields.programPlaceholder`)
    : t(`${KEY}.fields.programNone`)
})

function programLabel(program) {
  const label = `${program.code} · ${localName(program)}`
  return program.is_active === false ? `${label} (${t(`${KEY}.fields.programClosed`)})` : label
}

function noticeValues(notice) {
  return { count: notice.count ?? 0, years: notice.years ?? 0, hours: notice.hours ?? 0 }
}

const saveLabel = computed(() => {
  if (props.editor.saving) return t(`${KEY}.saving`)
  return props.editor.mode === 'edit' ? t(`${KEY}.save`) : t(`${KEY}.create`)
})

/* ---- Focus stays inside the panel while it is open ---------------------------------- */

const { focusFirst, restoreFocus, trapTab } = usePanelFocus(panelEl, () => props.editor.open)
</script>

<style scoped>
.linkish {
  display: inline;
  margin-inline-start: 6px;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  font-weight: 600;
  color: var(--ot-brand-700);
  cursor: pointer;
}

.linkish:hover {
  text-decoration: underline;
}

.linkish:focus-visible {
  outline: none;
  border-radius: 4px;
  box-shadow: var(--ot-ring);
}

.se {
  position: fixed;
  inset: 0;
  z-index: 1200;
  display: flex;
  justify-content: flex-end;
}

.se__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 45%, transparent);
  backdrop-filter: blur(3px);
}

.se__panel {
  position: relative;
  display: flex;
  flex-direction: column;
  width: min(560px, 100%);
  height: 100%;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
  outline: none;
}

/* ---- Head ------------------------------------------------------------------------- */

.se__head {
  position: relative;
  flex: none;
  padding: 20px 22px 18px;
  /* Clipped, not hidden: the orb reaches past the edge, and a hidden box can
     still be scrolled sideways when one of its tabs is brought into view. */
  overflow: clip;
  background: linear-gradient(135deg, #fffbeb, #fef3c7 55%, #fde68a);
  border-bottom: 1px solid var(--ot-border-soft);
}

.se__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.se__orb {
  position: absolute;
  inset-block-start: -70px;
  inset-inline-end: -40px;
  width: 210px;
  height: 210px;
  border-radius: 50%;
  background: radial-gradient(circle at 35% 35%, rgba(217, 119, 6, 0.3), transparent 68%);
  filter: blur(6px);
  animation: ot-drift 11s var(--ot-ease-in-out) infinite;
}

.se__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #b45309 9%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #b45309 9%, transparent) 1px, transparent 1px);
  background-size: 26px 26px;
  mask-image: radial-gradient(circle at 82% 10%, #000, transparent 72%);
}

.se__head-row {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 14px;
}

.se__titles {
  flex: 1;
  min-width: 0;
}

.se__eyebrow {
  margin: 0 0 2px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  text-transform: uppercase;
  color: #b45309;
}

.se__title {
  margin: 0 0 7px;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: #451a03;
  overflow-wrap: anywhere;
}

.se__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.se__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  max-width: 100%;
  height: 22px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #fff 70%, transparent);
  color: #92400e;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.se__chip i {
  font-size: 10px;
}

.se__chip--view {
  background: color-mix(in srgb, #451a03 12%, transparent);
}

.se__close {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 9px;
  background: color-mix(in srgb, #fff 60%, transparent);
  color: #92400e;
  font-size: 13px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.se__close:hover {
  background: #fff;
  transform: rotate(90deg);
}

.se__close:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Tabs, on the tinted header ------------------------------------------------------ */

.se__tabs {
  position: relative;
  display: flex;
  gap: 4px;
  margin-top: 14px;
  padding: 4px;
  border-radius: 12px;
  background: color-mix(in srgb, #fff 55%, transparent);
  overflow-x: auto;
  scrollbar-width: none;
}

.se__tab {
  position: relative;
  flex: 1 0 auto;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  height: 34px;
  padding: 0 12px;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: #92400e;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.se__tab-short {
  display: none;
}

/* On a phone the three parts share the bar: short names, no icons. */
@media (max-width: 420px) {
  .se__tab {
    flex: 1 1 0;
    min-width: 0;
    padding: 0 6px;
  }

  .se__tab i {
    display: none;
  }

  /* Still the tab's name for a screen reader; the short one is for the eye. */
  .se__tab-long {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
  }

  .se__tab-short {
    display: inline;
    overflow: hidden;
    text-overflow: ellipsis;
  }
}

.se__tab:hover:not(.is-on) {
  background: color-mix(in srgb, #fff 50%, transparent);
}

.se__tab.is-on {
  background: #fff;
  color: #451a03;
  box-shadow:
    0 1px 2px rgba(120, 53, 15, 0.12),
    0 6px 14px -8px rgba(120, 53, 15, 0.45);
}

.se__tab:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.se__flag {
  position: absolute;
  inset-block-start: 5px;
  inset-inline-end: 6px;
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #f59e0b;
}

.se__flag.is-problem {
  background: #e11d48;
}

/* ---- The record's waiting and missing states ------------------------------------------ */

.se__state {
  display: grid;
  justify-items: center;
  gap: 10px;
  padding: 40px 12px;
  text-align: center;
}

.se__state-icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 18px;
  background: color-mix(in srgb, var(--ot-amber) 14%, transparent);
  color: #b45309;
  font-size: 22px;
}

.se__state-text {
  margin: 0;
  max-width: 36ch;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-base);
}

.se__wait {
  display: grid;
  gap: 12px;
  padding: 18px 0;
}

.se__wait-block {
  height: 74px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(
    90deg,
    var(--ot-surface-2),
    color-mix(in srgb, var(--ot-amber) 8%, var(--ot-surface-2)),
    var(--ot-surface-2)
  );
  background-size: 200% 100%;
  animation: ot-shimmer 1.4s var(--ot-ease-in-out) infinite;
  animation-delay: calc(var(--i, 0) * 90ms);
}

.pane-enter-active,
.pane-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease);
}

.pane-enter-from {
  opacity: 0;
  transform: translateY(6px);
}

.pane-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}

/* ---- Body ------------------------------------------------------------------------- */

.se__body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 0 22px 20px;
}

.se__section {
  padding: 18px 0;
  border-top: 1px solid var(--ot-border-soft);
}

.se__section--first {
  border-top: none;
}

.se__sec-head {
  margin-bottom: 12px;
}

.se__sec-title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.se__sec-hint {
  margin: 2px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.se__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

.field--full {
  grid-column: 1 / -1;
}

@media (max-width: 560px) {
  .se__grid {
    grid-template-columns: minmax(0, 1fr);
  }
}

/* ---- Standing --------------------------------------------------------------------- */

.se__standing {
  display: flex;
  align-items: center;
  gap: 16px;
  padding: 14px 16px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
}

.se__facts {
  flex: 1;
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(72px, 1fr));
  gap: 10px;
  margin: 0;
  min-width: 0;
}

.se__facts dt {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.se__facts dd {
  margin: 1px 0 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

/* ---- Fields ----------------------------------------------------------------------- */

.field {
  display: grid;
  gap: 6px;
  min-width: 0;
}

.field__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.field__hint {
  margin: 0;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

.field__error {
  margin: 0;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #be123c;
}

.field--switch {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.field__switch-text {
  min-width: 0;
}

.field__switch-text .field__hint {
  margin-top: 2px;
}

.select {
  position: relative;
  display: flex;
  align-items: center;
  height: 40px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.select:focus-within {
  border-color: var(--ot-amber);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-amber) 18%, transparent);
}

.select.is-invalid {
  border-color: var(--ot-danger);
}

.select__icon {
  position: absolute;
  inset-inline-start: 12px;
  color: var(--ot-text-faint);
  font-size: 13px;
  pointer-events: none;
}

.select__field {
  width: 100%;
  height: 100%;
  padding-inline: 34px;
  border: none;
  border-radius: inherit;
  background: none;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
}

.select__field:focus {
  outline: none;
}

.select__field:disabled {
  color: var(--ot-text-muted);
  cursor: not-allowed;
}

.select__chev {
  position: absolute;
  inset-inline-end: 12px;
  color: var(--ot-text-faint);
  font-size: 11px;
  pointer-events: none;
}

/* ---- Study status ------------------------------------------------------------------ */

.statuses {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
}

@media (max-width: 480px) {
  .statuses {
    grid-template-columns: minmax(0, 1fr);
  }
}

.statuses__item {
  --tone: var(--ot-text-faint);
  display: grid;
  gap: 2px;
  justify-items: center;
  padding: 10px 8px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  text-align: center;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.statuses__item.is-regular {
  --tone: var(--ot-emerald);
}

.statuses__item.is-suspended {
  --tone: var(--ot-amber);
}

.statuses__item.is-graduated {
  --tone: #7c3aed;
}

.statuses__item i {
  font-size: 15px;
  color: var(--tone);
}

.statuses__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.statuses__item small {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
  line-height: var(--ot-lh-tight);
}

.statuses__item:hover:not(:disabled) {
  transform: translateY(-1px);
  border-color: color-mix(in srgb, var(--tone) 45%, var(--ot-border));
}

.statuses__item.is-on {
  border-color: var(--tone);
  background: color-mix(in srgb, var(--tone) 9%, var(--ot-surface));
}

.statuses__item:disabled {
  cursor: not-allowed;
  opacity: 0.65;
}

.statuses__item:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Password ----------------------------------------------------------------------- */

.pw {
  display: flex;
  align-items: center;
  gap: 6px;
}

.pw__field {
  flex: 1;
  min-width: 0;
}

.pw__tool {
  flex: none;
  display: grid;
  place-items: center;
  width: 38px;
  height: 40px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font-size: 13px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.pw__tool:hover:not(:disabled) {
  background: var(--ot-surface-3);
  color: var(--ot-text);
}

.pw__tool:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.pw__tool:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Notices ------------------------------------------------------------------------ */

.se__warn {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 12px 0 0;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-amber) 13%, transparent);
  color: #92400e;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

.se__warn--info {
  background: color-mix(in srgb, var(--ot-emerald) 12%, transparent);
  color: #047857;
}

.se__warn i {
  margin-top: 2px;
  font-size: 12px;
}

/* ---- Foot ---------------------------------------------------------------------------- */

.se__foot {
  flex: none;
  padding: 12px 22px;
  border-top: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
}

.se__foot-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.se__foot-row--warn {
  flex-wrap: wrap;
}

.se__status {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.se__error {
  display: flex;
  align-items: center;
  gap: 7px;
  color: #be123c;
}

.se__dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--ot-amber);
  animation: ot-blink 1.7s var(--ot-ease-in-out) infinite;
}

.se__foot-actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

/* ---- Motion ---------------------------------------------------------------------------- */

.drawer-enter-active .se__panel,
.drawer-leave-active .se__panel {
  transition: transform var(--ot-d-base) var(--ot-ease-out);
}

.drawer-enter-active .se__scrim,
.drawer-leave-active .se__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-from .se__panel,
.drawer-leave-to .se__panel {
  transform: translateX(100%);
}

html[dir='rtl'] .drawer-enter-from .se__panel,
html[dir='rtl'] .drawer-leave-to .se__panel {
  transform: translateX(-100%);
}

.drawer-enter-from .se__scrim,
.drawer-leave-to .se__scrim {
  opacity: 0;
}

.foot-enter-active,
.foot-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease);
}

.foot-enter-from,
.foot-leave-to {
  opacity: 0;
  transform: translateY(4px);
}

@media (prefers-reduced-motion: reduce) {
  .se__orb,
  .se__dot,
  .se__wait-block {
    animation: none;
  }

  .pane-enter-active,
  .pane-leave-active {
    transition: none;
  }

  .drawer-enter-active .se__panel,
  .drawer-leave-active .se__panel {
    transition: none;
  }
}
</style>
