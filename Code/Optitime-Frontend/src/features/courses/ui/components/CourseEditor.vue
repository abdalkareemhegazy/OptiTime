<template>
  <Teleport to="body">
    <transition name="drawer" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div
        v-if="editor.open"
        class="ce"
        @keydown.esc.stop="editor.requestClose()"
        @keydown.tab="trapTab"
      >
        <div class="ce__scrim" aria-hidden="true" @click="editor.requestClose()"></div>

        <aside
          ref="panelEl"
          class="ce__panel"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          tabindex="-1"
        >
          <header class="ce__head">
            <span class="ce__cover" aria-hidden="true">
              <span class="ce__orb"></span>
              <span class="ce__mesh"></span>
            </span>

            <div class="ce__head-row">
              <span class="ce__badge" aria-hidden="true">
                <i class="bi bi-journal-bookmark"></i>
              </span>
              <div class="ce__titles">
                <p class="ce__eyebrow">{{ t(`${KEY}.titles.${editor.mode}`) }}</p>
                <h2 :id="titleId" class="ce__title">
                  <span v-if="editor.draft.code" class="ce__code" dir="ltr">{{
                    editor.draft.code
                  }}</span>
                  {{ previewName }}
                </h2>
                <div class="ce__chips">
                  <span class="ce__chip">
                    <i class="bi bi-calendar2-week" aria-hidden="true"></i>
                    {{ t(`${KEY}.chips.weekly`, { count: editor.weeklySessions }) }}
                  </span>
                  <span v-if="editor.view?.sessions" class="ce__chip">
                    <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i>
                    {{ t(`${KEY}.chips.lectures`, { count: editor.view.sessions }) }}
                  </span>
                  <span v-if="editor.readOnly" class="ce__chip ce__chip--view">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnly`) }}
                  </span>
                </div>
              </div>
              <button
                type="button"
                class="ce__close"
                :aria-label="t(`${KEY}.close`)"
                @click="editor.requestClose()"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
          </header>

          <div class="ce__body">
            <!-- What the course is -->
            <section class="ce__section ce__section--first">
              <div class="ce__sec-head">
                <h3 class="ce__sec-title">{{ t(`${KEY}.sections.identity`) }}</h3>
                <p class="ce__sec-hint">{{ t(`${KEY}.sections.identityHint`) }}</p>
              </div>

              <div class="ce__grid">
                <div class="field">
                  <label class="field__label" :for="`${uid}-code`">{{
                    t(`${KEY}.fields.code`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-upc"
                    :input-id="`${uid}-code`"
                    :invalid="Boolean(editor.errors.code)"
                    :model-value="editor.draft.code"
                    :placeholder="t(`${KEY}.fields.codePlaceholder`)"
                    @update:model-value="editor.setField('code', $event)"
                  />
                  <p v-if="editor.errors.code" class="field__error">{{ editor.errors.code }}</p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.codeHint`) }}</p>
                </div>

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
                      <option value="">{{ t(`${KEY}.fields.anyFaculty`) }}</option>
                      <option v-for="faculty in faculties" :key="faculty.id" :value="faculty.id">
                        {{ entityName(faculty, locale) }}
                      </option>
                    </select>
                    <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
                  </div>
                </div>

                <div class="field field--full">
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
                      <option value="">{{ t(`${KEY}.fields.chooseDepartment`) }}</option>
                      <option
                        v-for="option in editor.departmentOptions"
                        :key="option.id"
                        :value="option.id"
                      >
                        {{ departmentLabel(option) }}
                      </option>
                    </select>
                    <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
                  </div>
                  <p v-if="editor.errors.department_id" class="field__error">
                    {{ editor.errors.department_id }}
                  </p>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-name-ar`">{{
                    t(`${KEY}.fields.nameAr`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-translate"
                    :input-id="`${uid}-name-ar`"
                    :invalid="Boolean(editor.errors.name_ar)"
                    :model-value="editor.draft.name_ar"
                    :placeholder="t(`${KEY}.fields.nameArPlaceholder`)"
                    @update:model-value="editor.setField('name_ar', $event)"
                  />
                  <p v-if="editor.errors.name_ar" class="field__error">
                    {{ editor.errors.name_ar }}
                  </p>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-name-en`">{{
                    t(`${KEY}.fields.nameEn`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-translate"
                    :input-id="`${uid}-name-en`"
                    :invalid="Boolean(editor.errors.name_en)"
                    :model-value="editor.draft.name_en"
                    :placeholder="t(`${KEY}.fields.nameEnPlaceholder`)"
                    @update:model-value="editor.setField('name_en', $event)"
                  />
                  <p v-if="editor.errors.name_en" class="field__error">
                    {{ editor.errors.name_en }}
                  </p>
                </div>
              </div>
            </section>

            <!-- How many lectures it needs -->
            <section class="ce__section">
              <div class="ce__sec-head">
                <h3 class="ce__sec-title">{{ t(`${KEY}.sections.load`) }}</h3>
                <p class="ce__sec-hint">{{ t(`${KEY}.sections.loadHint`) }}</p>
              </div>

              <div class="ce__grid ce__grid--three">
                <div v-for="field in HOUR_FIELDS" :key="field.name" class="field">
                  <label class="field__label" :for="`${uid}-${field.name}`">{{
                    t(`${KEY}.fields.${field.label}`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    :icon="field.icon"
                    :input-id="`${uid}-${field.name}`"
                    :invalid="Boolean(editor.errors[field.name])"
                    :model-value="String(editor.draft[field.name] ?? '')"
                    :placeholder="field.optional ? t(`${KEY}.fields.sameAsRequired`) : ''"
                    type="number"
                    @update:model-value="editor.setField(field.name, $event)"
                  />
                  <p v-if="editor.errors[field.name]" class="field__error">
                    {{ editor.errors[field.name] }}
                  </p>
                </div>
              </div>
              <p class="field__hint ce__after">{{ t(`${KEY}.fields.hoursHint`) }}</p>
            </section>

            <!-- Who may take it -->
            <section class="ce__section">
              <div class="ce__sec-head">
                <h3 class="ce__sec-title">{{ t(`${KEY}.sections.audience`) }}</h3>
                <p class="ce__sec-hint">{{ t(`${KEY}.sections.audienceHint`) }}</p>
              </div>

              <div class="ce__grid">
                <div v-for="field in YEAR_FIELDS" :key="field.name" class="field">
                  <label class="field__label" :for="`${uid}-${field.name}`">{{
                    t(`${KEY}.fields.${field.label}`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    :icon="field.icon"
                    :input-id="`${uid}-${field.name}`"
                    :invalid="Boolean(editor.errors[field.name])"
                    :model-value="String(editor.draft[field.name] ?? '')"
                    :placeholder="t(`${KEY}.fields.anyYear`)"
                    type="number"
                    @update:model-value="editor.setField(field.name, $event)"
                  />
                  <p v-if="editor.errors[field.name]" class="field__error">
                    {{ editor.errors[field.name] }}
                  </p>
                </div>
              </div>
              <p v-if="editor.programmeYears" class="field__hint ce__after">
                {{ t(`${KEY}.fields.programmeYears`, { count: editor.programmeYears }) }}
              </p>

              <div class="pre">
                <div class="pre__head">
                  <span class="field__label">{{ t(`${KEY}.fields.prerequisites`) }}</span>
                  <span class="pre__count">{{
                    t(`${KEY}.fields.chosenCount`, {
                      count: editor.draft.prerequisite_course_ids.length,
                    })
                  }}</span>
                </div>
                <label class="pre__search">
                  <i class="bi bi-search" aria-hidden="true"></i>
                  <input
                    :aria-label="t(`${KEY}.fields.prerequisiteSearch`)"
                    :placeholder="t(`${KEY}.fields.prerequisiteSearch`)"
                    spellcheck="false"
                    type="search"
                    :value="editor.prerequisiteQuery"
                    @input="editor.setPrerequisiteQuery($event.target.value)"
                  />
                </label>
                <ul v-if="editor.prerequisiteChoices.length" class="pre__list">
                  <li v-for="item in editor.prerequisiteChoices" :key="item.id">
                    <button
                      type="button"
                      class="pick"
                      :class="{ 'is-on': item.chosen }"
                      role="checkbox"
                      :aria-checked="item.chosen ? 'true' : 'false'"
                      :disabled="editor.readOnly || item.loops"
                      :title="item.loops ? t(`${KEY}.fields.prerequisiteLoop`) : ''"
                      @click="editor.togglePrerequisite(item.id)"
                    >
                      <span class="pick__box" aria-hidden="true"><i class="bi bi-check2"></i></span>
                      <code class="pick__code" dir="ltr">{{ item.code }}</code>
                      <span class="pick__name">{{ item.name }}</span>
                      <span v-if="item.loops" class="pick__tag pick__tag--hard">
                        {{ t(`${KEY}.fields.loopTag`) }}
                      </span>
                    </button>
                  </li>
                </ul>
                <p v-else class="pre__empty">{{ t(`${KEY}.fields.noCourses`) }}</p>
                <p v-if="editor.errors.prerequisite_course_ids" class="field__error">
                  {{ editor.errors.prerequisite_course_ids }}
                </p>
              </div>
            </section>

            <!-- Sections and their teachers -->
            <section class="ce__section">
              <div class="ce__sec-head">
                <h3 class="ce__sec-title">{{ t(`${KEY}.sections.teaching`) }}</h3>
                <p class="ce__sec-hint">{{ t(`${KEY}.sections.teachingHint`) }}</p>
              </div>

              <ol v-if="editor.draft.sections.length" class="secs">
                <li
                  v-for="(section, index) in editor.draft.sections"
                  :key="section.key"
                  class="sedit"
                  :class="{ 'is-locked': facts(index).locked }"
                >
                  <div class="sedit__row">
                    <div class="seg" role="radiogroup" :aria-label="t(`${KEY}.section.type`)">
                      <button
                        v-for="type in SECTION_TYPES"
                        :key="type"
                        type="button"
                        class="seg__item"
                        :class="{ 'is-on': section.section_type === type }"
                        role="radio"
                        :aria-checked="section.section_type === type ? 'true' : 'false'"
                        :disabled="editor.readOnly || facts(index).locked"
                        @click="editor.setSectionField(section.key, 'section_type', type)"
                      >
                        <i :class="TYPE_ICONS[type]" aria-hidden="true"></i>
                        {{ t(`${PAGE}.sectionTypes.${type}`) }}
                      </button>
                    </div>
                    <span
                      v-if="facts(index).locked"
                      class="sedit__lock"
                      :title="t(`${KEY}.section.locked`)"
                    >
                      <i class="bi bi-lock-fill" aria-hidden="true"></i>
                      {{ t(`${KEY}.section.lockedShort`) }}
                    </span>
                    <button
                      v-if="!editor.readOnly"
                      type="button"
                      class="sedit__remove"
                      :disabled="facts(index).locked"
                      :aria-label="
                        facts(index).locked
                          ? t(`${KEY}.section.locked`)
                          : t(`${KEY}.section.remove`)
                      "
                      :title="
                        facts(index).locked
                          ? t(`${KEY}.section.locked`)
                          : t(`${KEY}.section.remove`)
                      "
                      @click="editor.removeSection(section.key)"
                    >
                      <i class="bi bi-trash3" aria-hidden="true"></i>
                    </button>
                  </div>

                  <div class="ce__grid">
                    <div class="field">
                      <label class="field__label" :for="`${uid}-${section.key}-name`">{{
                        t(`${KEY}.section.name`)
                      }}</label>
                      <SettingsInput
                        :disabled="editor.readOnly"
                        icon="bi bi-tag"
                        :input-id="`${uid}-${section.key}-name`"
                        :invalid="Boolean(editor.errors[`sections.${section.key}.section_name`])"
                        :model-value="section.section_name"
                        @update:model-value="
                          editor.setSectionField(section.key, 'section_name', $event)
                        "
                      />
                      <p
                        v-if="editor.errors[`sections.${section.key}.section_name`]"
                        class="field__error"
                      >
                        {{ editor.errors[`sections.${section.key}.section_name`] }}
                      </p>
                    </div>

                    <div class="field">
                      <label class="field__label" :for="`${uid}-${section.key}-capacity`">{{
                        t(`${KEY}.section.capacity`)
                      }}</label>
                      <SettingsInput
                        :disabled="editor.readOnly"
                        icon="bi bi-people"
                        :input-id="`${uid}-${section.key}-capacity`"
                        :invalid="Boolean(editor.errors[`sections.${section.key}.capacity`])"
                        :model-value="String(section.capacity ?? '')"
                        type="number"
                        @update:model-value="
                          editor.setSectionField(section.key, 'capacity', $event)
                        "
                      />
                      <p
                        v-if="editor.errors[`sections.${section.key}.capacity`]"
                        class="field__error"
                      >
                        {{ editor.errors[`sections.${section.key}.capacity`] }}
                      </p>
                      <p v-else-if="facts(index).roomLimit" class="field__hint">
                        {{ t(`${KEY}.section.roomLimit`, { count: facts(index).roomLimit }) }}
                      </p>
                    </div>

                    <!-- How this group is taught, when it is not what the
                         credit hours imply: three hours of theory a week and
                         an hour and a half of lab is an ordinary timetable. -->
                    <div class="field">
                      <label class="field__label" :for="`${uid}-${section.key}-meetings`">{{
                        t(`${KEY}.section.meetings`)
                      }}</label>
                      <SettingsInput
                        :disabled="editor.readOnly"
                        icon="bi bi-calendar2-week"
                        :input-id="`${uid}-${section.key}-meetings`"
                        :invalid="
                          Boolean(editor.errors[`sections.${section.key}.meetings_per_week`])
                        "
                        :model-value="String(section.meetings_per_week ?? '')"
                        :placeholder="t(`${KEY}.section.auto`)"
                        type="number"
                        @update:model-value="
                          editor.setSectionField(section.key, 'meetings_per_week', $event)
                        "
                      />
                      <p
                        v-if="editor.errors[`sections.${section.key}.meetings_per_week`]"
                        class="field__error"
                      >
                        {{ editor.errors[`sections.${section.key}.meetings_per_week`] }}
                      </p>
                      <p v-else class="field__hint">{{ t(`${KEY}.section.meetingsHint`) }}</p>
                    </div>

                    <div class="field">
                      <label class="field__label" :for="`${uid}-${section.key}-length`">{{
                        t(`${KEY}.section.meetingMinutes`)
                      }}</label>
                      <SettingsInput
                        :disabled="editor.readOnly"
                        icon="bi bi-hourglass"
                        :input-id="`${uid}-${section.key}-length`"
                        :invalid="Boolean(editor.errors[`sections.${section.key}.meeting_minutes`])"
                        :model-value="String(section.meeting_minutes ?? '')"
                        :placeholder="t(`${KEY}.section.auto`)"
                        type="number"
                        @update:model-value="
                          editor.setSectionField(section.key, 'meeting_minutes', $event)
                        "
                      />
                      <p
                        v-if="editor.errors[`sections.${section.key}.meeting_minutes`]"
                        class="field__error"
                      >
                        {{ editor.errors[`sections.${section.key}.meeting_minutes`] }}
                      </p>
                      <p v-else class="field__hint">{{ t(`${KEY}.section.meetingMinutesHint`) }}</p>
                    </div>
                  </div>

                  <p class="sedit__facts">
                    <span>
                      <i class="bi bi-calendar2-week" aria-hidden="true"></i>
                      {{
                        t(`${KEY}.section.weekly`, {
                          count: facts(index).weeklySessions,
                          units: facts(index).units,
                        })
                      }}
                    </span>
                    <span v-if="facts(index).usage?.sessions">
                      <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i>
                      {{ t(`${KEY}.section.lectures`, { count: facts(index).usage.sessions }) }}
                    </span>
                  </p>

                  <p v-if="facts(index).tooBig" class="flag flag--hard">
                    <i class="bi bi-arrows-angle-expand" aria-hidden="true"></i>
                    {{ t(`${KEY}.section.tooBig`, { count: facts(index).roomLimit }) }}
                  </p>
                  <p v-if="facts(index).noLab" class="flag flag--hard">
                    <i class="bi bi-pc-display-horizontal" aria-hidden="true"></i>
                    {{ t(`${KEY}.section.noLab`) }}
                  </p>
                  <p v-if="facts(index).teachersOff" class="flag flag--hard">
                    <i class="bi bi-person-slash" aria-hidden="true"></i>
                    {{ t(`${KEY}.section.teachersOff`) }}
                  </p>

                  <div class="teachers">
                    <span class="field__label">{{ t(`${KEY}.section.teachers`) }}</span>

                    <ul v-if="section.instructor_ids.length" class="teachers__chosen">
                      <li
                        v-for="id in section.instructor_ids"
                        :key="id"
                        class="tchip"
                        :class="{
                          'is-off': person(id) && !person(id).isActive,
                          'is-over': person(id)?.over,
                        }"
                      >
                        <i
                          v-if="editor.teacherLocked(section, id)"
                          class="bi bi-lock-fill tchip__lock"
                          aria-hidden="true"
                        ></i>
                        <span class="tchip__name">{{
                          person(id)?.name || t(`${KEY}.section.unknownTeacher`)
                        }}</span>
                        <span v-if="person(id) && !person(id).isActive" class="tchip__tag">{{
                          t(`${KEY}.section.teacherOff`)
                        }}</span>
                        <span v-else-if="person(id)?.over" class="tchip__tag">{{
                          t(`${KEY}.section.teacherOver`)
                        }}</span>
                        <button
                          v-if="!editor.readOnly"
                          type="button"
                          class="tchip__remove"
                          :disabled="editor.teacherLocked(section, id)"
                          :aria-label="
                            editor.teacherLocked(section, id)
                              ? t(`${KEY}.section.teacherLocked`)
                              : t(`${KEY}.section.removeTeacher`)
                          "
                          :title="
                            editor.teacherLocked(section, id)
                              ? t(`${KEY}.section.teacherLocked`)
                              : t(`${KEY}.section.removeTeacher`)
                          "
                          @click="editor.toggleTeacher(section.key, id)"
                        >
                          <i class="bi bi-x" aria-hidden="true"></i>
                        </button>
                      </li>
                    </ul>
                    <p v-else class="flag flag--warn">
                      <i class="bi bi-person-exclamation" aria-hidden="true"></i>
                      {{ t(`${KEY}.section.noTeacher`) }}
                    </p>

                    <button
                      v-if="!editor.readOnly"
                      type="button"
                      class="teachers__add"
                      :aria-expanded="editor.teacherPicker.key === section.key ? 'true' : 'false'"
                      @click="editor.openTeacherPicker(section.key)"
                    >
                      <i
                        :class="
                          editor.teacherPicker.key === section.key
                            ? 'bi bi-chevron-up'
                            : 'bi bi-person-plus'
                        "
                        aria-hidden="true"
                      ></i>
                      {{
                        editor.teacherPicker.key === section.key
                          ? t(`${KEY}.section.closePicker`)
                          : t(`${KEY}.section.addTeacher`)
                      }}
                    </button>

                    <div v-if="editor.teacherPicker.key === section.key" class="picker">
                      <label class="pre__search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <input
                          :aria-label="t(`${KEY}.section.teacherSearch`)"
                          :placeholder="t(`${KEY}.section.teacherSearch`)"
                          spellcheck="false"
                          type="search"
                          :value="editor.teacherPicker.query"
                          @input="editor.setTeacherQuery($event.target.value)"
                        />
                      </label>
                      <ul v-if="editor.teacherChoices.length" class="pre__list">
                        <li v-for="choice in editor.teacherChoices" :key="choice.id">
                          <button
                            type="button"
                            class="pick"
                            :class="{ 'is-on': choice.chosen }"
                            role="checkbox"
                            :aria-checked="choice.chosen ? 'true' : 'false'"
                            :disabled="choice.locked"
                            :title="choice.locked ? t(`${KEY}.section.teacherLocked`) : ''"
                            @click="editor.toggleTeacher(section.key, choice.id)"
                          >
                            <span class="pick__box" aria-hidden="true">
                              <i class="bi bi-check2"></i>
                            </span>
                            <span class="pick__text">
                              <span class="pick__name">{{ choice.name }}</span>
                              <small>{{
                                t(`${KEY}.section.teacherHours`, {
                                  planned: choice.plannedHours,
                                  max: choice.maxHours,
                                })
                              }}</small>
                            </span>
                            <span v-if="choice.sameDepartment" class="pick__tag">{{
                              t(`${KEY}.section.sameDepartment`)
                            }}</span>
                            <span v-if="!choice.isActive" class="pick__tag pick__tag--muted">{{
                              t(`${KEY}.section.teacherOff`)
                            }}</span>
                            <span v-else-if="choice.over" class="pick__tag pick__tag--hard">{{
                              t(`${KEY}.section.teacherOver`)
                            }}</span>
                          </button>
                        </li>
                      </ul>
                      <p v-else class="pre__empty">{{ t(`${KEY}.section.noTeachers`) }}</p>
                    </div>
                    <p
                      v-if="editor.errors[`sections.${section.key}.instructor_ids`]"
                      class="field__error"
                    >
                      {{ editor.errors[`sections.${section.key}.instructor_ids`] }}
                    </p>
                  </div>
                </li>
              </ol>
              <p v-else class="ce__empty">{{ t(`${KEY}.noSectionsYet`) }}</p>

              <div v-if="!editor.readOnly" class="secs__add">
                <button
                  type="button"
                  class="addbtn"
                  :disabled="atLimit"
                  @click="editor.addSection('room')"
                >
                  <i class="bi bi-easel2" aria-hidden="true"></i>
                  {{ t(`${KEY}.addRoom`) }}
                </button>
                <button
                  type="button"
                  class="addbtn"
                  :disabled="atLimit"
                  @click="editor.addSection('lab')"
                >
                  <i class="bi bi-pc-display-horizontal" aria-hidden="true"></i>
                  {{ t(`${KEY}.addLab`) }}
                </button>
                <span v-if="atLimit" class="field__hint">{{
                  t(`${KEY}.sectionsLimit`, { count: editor.maxSections })
                }}</span>
              </div>

              <p
                v-for="notice in editor.notices"
                :key="notice.key"
                class="ce__notice"
                :class="`ce__notice--${notice.tone}`"
              >
                <i :class="NOTICE_ICONS[notice.tone]" aria-hidden="true"></i>
                {{ t(`${KEY}.notices.${notice.key}`, { count: notice.count ?? 0 }) }}
              </p>
            </section>
          </div>

          <footer class="ce__foot">
            <transition name="foot" mode="out-in">
              <div
                v-if="editor.confirmingDiscard"
                key="discard"
                class="ce__foot-row ce__foot-row--warn"
              >
                <p class="ce__status">
                  <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                  {{ t(`${KEY}.discardText`) }}
                </p>
                <div class="ce__foot-actions">
                  <AppActionButton variant="quiet" @click="editor.keepEditing()">
                    {{ t(`${KEY}.keepEditing`) }}
                  </AppActionButton>
                  <AppActionButton
                    icon="bi bi-arrow-counterclockwise"
                    variant="danger"
                    @click="editor.discard()"
                  >
                    {{ t(`${KEY}.discard`) }}
                  </AppActionButton>
                </div>
              </div>

              <div v-else key="main" class="ce__foot-row">
                <p class="ce__status" role="status" aria-live="polite">
                  <template v-if="editor.serverError">
                    <span class="ce__error">
                      <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                      {{ editor.serverError }}
                    </span>
                  </template>
                  <template v-else-if="editor.readOnly">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnlyHint`) }}
                  </template>
                  <template v-else-if="editor.dirty">
                    <span class="ce__dot" aria-hidden="true"></span>
                    {{ t(`${KEY}.unsaved`) }}
                  </template>
                  <template v-else-if="editor.mode === 'edit'">{{
                    t(`${KEY}.noChanges`)
                  }}</template>
                </p>

                <div class="ce__foot-actions">
                  <AppActionButton variant="quiet" @click="editor.requestClose()">
                    {{ editor.readOnly ? t(`${KEY}.close`) : t(`${KEY}.cancel`) }}
                  </AppActionButton>
                  <AppActionButton
                    v-if="!editor.readOnly"
                    icon="bi bi-check2"
                    :loading="editor.saving"
                    variant="primary"
                    @click="editor.save()"
                  >
                    {{ saveLabel }}
                  </AppActionButton>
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
import AppActionButton from '@/components/common/AppActionButton.vue'
import { SECTION_TYPES } from '@/features/courses/lib/courseCatalog'
import { entityName } from '@/features/organization/lib/orgStructure'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'

const PAGE = 'pages.coursesManagement'
const KEY = 'pages.coursesManagement.editor'

const TYPE_ICONS = { room: 'bi bi-easel2', lab: 'bi bi-pc-display-horizontal' }
const NOTICE_ICONS = {
  hard: 'bi bi-exclamation-octagon-fill',
  warn: 'bi bi-exclamation-triangle-fill',
  info: 'bi bi-info-circle-fill',
}

const HOUR_FIELDS = [
  { name: 'required_hours', label: 'requiredHours', icon: 'bi bi-clock', optional: false },
  { name: 'room_consumed_hours', label: 'roomHours', icon: 'bi bi-easel2', optional: true },
  {
    name: 'lab_consumed_hours',
    label: 'labHours',
    icon: 'bi bi-pc-display-horizontal',
    optional: true,
  },
]

const YEAR_FIELDS = [
  { name: 'min_student_year_level', label: 'minYear', icon: 'bi bi-arrow-down-short' },
  { name: 'max_student_year_level', label: 'maxYear', icon: 'bi bi-arrow-up-short' },
]

const props = defineProps({
  /** The reactive object returned by useCourseEditor. */
  editor: { type: Object, required: true },
  faculties: { type: Array, default: () => [] },
  /** Instructor id → name, activity and load, to label chosen teachers. */
  instructorIndex: { type: Map, default: () => new Map() },
})

const { t, locale } = useI18n()
const uid = `ce-${Math.random().toString(36).slice(2, 8)}`
const titleId = `${uid}-title`
const panelEl = ref(null)
let lastFocused = null

const EMPTY_FACTS = {}

function facts(index) {
  return props.editor.sectionFacts[index] || EMPTY_FACTS
}

function person(id) {
  return props.instructorIndex.get(id) || null
}

function departmentLabel(option) {
  const name = entityName(option.entity, locale.value)
  return option.faculty ? `${entityName(option.faculty, locale.value)} — ${name}` : name
}

const previewName = computed(() => {
  const draft = props.editor.draft
  const name =
    locale.value === 'ar' ? draft.name_ar || draft.name_en : draft.name_en || draft.name_ar
  return String(name || '').trim() || t(`${KEY}.untitled`)
})

const atLimit = computed(() => props.editor.draft.sections.length >= props.editor.maxSections)

const saveLabel = computed(() => {
  if (props.editor.saving) return t(`${KEY}.saving`)
  return props.editor.mode === 'edit' ? t(`${KEY}.save`) : t(`${KEY}.create`)
})

/* ---- Focus stays inside the panel while it is open ---------------------------------- */

const FOCUSABLE =
  'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'

watch(
  () => props.editor.open,
  (open) => {
    if (open) lastFocused = document.activeElement
  },
)

async function focusFirst() {
  await nextTick()
  const first = panelEl.value?.querySelector(FOCUSABLE)
  ;(first ?? panelEl.value)?.focus()
}

function restoreFocus() {
  if (lastFocused instanceof HTMLElement) lastFocused.focus()
  lastFocused = null
}

function trapTab(event) {
  const nodes = [...(panelEl.value?.querySelectorAll(FOCUSABLE) ?? [])]
  if (!nodes.length) return
  const first = nodes[0]
  const last = nodes[nodes.length - 1]
  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault()
    first.focus()
  }
}
</script>

<style scoped>
.ce {
  position: fixed;
  inset: 0;
  z-index: 1200;
  display: flex;
  justify-content: flex-end;
}

.ce__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 45%, transparent);
  backdrop-filter: blur(3px);
}

.ce__panel {
  position: relative;
  display: flex;
  flex-direction: column;
  width: min(720px, 100%);
  height: 100%;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
  outline: none;
}

/* ---- Head ------------------------------------------------------------------------- */

.ce__head {
  position: relative;
  flex: none;
  padding: 20px 22px 18px;
  overflow: hidden;
  background: linear-gradient(135deg, #f0f9ff, #e0f2fe 55%, #bae6fd);
  border-bottom: 1px solid var(--ot-border-soft);
}

.ce__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.ce__orb {
  position: absolute;
  inset-block-start: -70px;
  inset-inline-end: -40px;
  width: 210px;
  height: 210px;
  border-radius: 50%;
  background: radial-gradient(circle at 35% 35%, rgba(2, 132, 199, 0.28), transparent 68%);
  filter: blur(6px);
  animation: float 11s var(--ot-ease-in-out) infinite;
}

@keyframes float {
  50% {
    transform: translate3d(-14px, 12px, 0) scale(1.07);
  }
}

.ce__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #0369a1 9%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #0369a1 9%, transparent) 1px, transparent 1px);
  background-size: 26px 26px;
  mask-image: radial-gradient(circle at 82% 10%, #000, transparent 72%);
}

.ce__head-row {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 14px;
}

.ce__badge {
  flex: none;
  display: grid;
  place-items: center;
  width: 48px;
  height: 48px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, #fff 68%, transparent);
  color: #0369a1;
  font-size: 20px;
}

.ce__titles {
  flex: 1;
  min-width: 0;
}

.ce__eyebrow {
  margin: 0 0 2px;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: #0369a1;
}

.ce__title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
  margin: 0 0 7px;
  font-size: var(--ot-t-lg);
  font-weight: 900;
  color: #082f49;
  overflow-wrap: anywhere;
}

.ce__code {
  padding: 2px 8px;
  border-radius: 8px;
  background: color-mix(in srgb, #fff 72%, transparent);
  color: #075985;
  font-family: ui-monospace, 'SFMono-Regular', Menlo, monospace;
  font-size: 0.8rem;
}

.ce__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.ce__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 22px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #fff 70%, transparent);
  color: #075985;
  font-size: 0.66rem;
  font-weight: 700;
  white-space: nowrap;
}

.ce__chip i {
  font-size: 10px;
}

.ce__chip--view {
  background: color-mix(in srgb, #082f49 12%, transparent);
}

.ce__close {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 9px;
  background: color-mix(in srgb, #fff 60%, transparent);
  color: #075985;
  font-size: 13px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.ce__close:hover {
  background: #fff;
  transform: rotate(90deg);
}

.ce__close:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Body ------------------------------------------------------------------------- */

.ce__body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 0 22px 20px;
}

.ce__section {
  padding: 18px 0;
  border-top: 1px solid var(--ot-border-soft);
}

.ce__section--first {
  border-top: none;
}

.ce__sec-head {
  margin-bottom: 12px;
}

.ce__sec-title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.ce__sec-hint {
  margin: 2px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.ce__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

.ce__grid--three {
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.field--full {
  grid-column: 1 / -1;
}

.ce__after {
  margin-top: 8px !important;
}

@media (max-width: 600px) {
  .ce__grid,
  .ce__grid--three {
    grid-template-columns: minmax(0, 1fr);
  }
}

/* ---- Fields ----------------------------------------------------------------------- */

.field {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
  min-width: 0;
}

.field__label {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
}

.field__hint {
  margin: 0;
  font-size: 0.66rem;
  color: var(--ot-text-faint);
}

.field__error {
  margin: 0;
  font-size: 0.66rem;
  font-weight: 700;
  color: #be123c;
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
  border-color: #0284c7;
  box-shadow: 0 0 0 3px color-mix(in srgb, #0284c7 17%, transparent);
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
  min-width: 0;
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

/* ---- Pick lists (prerequisites and teachers) -------------------------------------- */

.pre {
  margin-top: 16px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
  overflow: hidden;
}

.pre__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 10px 12px;
  border-bottom: 1px solid var(--ot-border-soft);
}

.pre__count {
  font-size: 0.66rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.pre__search {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 8px 12px;
  border-bottom: 1px solid var(--ot-border-soft);
  background: var(--ot-surface);
}

.pre__search i {
  color: var(--ot-text-faint);
  font-size: 12px;
}

.pre__search input {
  flex: 1;
  min-width: 0;
  border: none;
  background: none;
  font: inherit;
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
}

.pre__search input:focus {
  outline: none;
}

.pre__search input::-webkit-search-cancel-button {
  display: none;
}

.pre__list {
  margin: 0;
  padding: 0;
  max-height: 220px;
  overflow-y: auto;
  list-style: none;
}

.pre__empty {
  margin: 0;
  padding: 16px 12px;
  text-align: center;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.pick {
  display: flex;
  align-items: center;
  gap: 9px;
  width: 100%;
  padding: 8px 12px;
  border: none;
  border-bottom: 1px solid var(--ot-border-soft);
  background: none;
  text-align: start;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.pick:hover:not(:disabled) {
  background: color-mix(in srgb, #0284c7 6%, transparent);
}

.pick:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.pick:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.pick__box {
  flex: none;
  display: grid;
  place-items: center;
  width: 18px;
  height: 18px;
  border: 1.5px solid var(--ot-border);
  border-radius: 5px;
  background: var(--ot-surface);
  color: #fff;
  font-size: 10px;
}

.pick__box i {
  opacity: 0;
}

.pick.is-on .pick__box {
  border-color: #0284c7;
  background: #0284c7;
}

.pick.is-on .pick__box i {
  opacity: 1;
}

.pick__code {
  flex: none;
  font-size: 0.66rem;
  font-weight: 800;
  color: #075985;
}

.pick__text {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  min-width: 0;
}

.pick__name {
  flex: 1;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.pick__text small {
  font-size: 0.62rem;
  color: var(--ot-text-faint);
}

.pick__tag {
  flex: none;
  padding: 2px 7px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #0284c7 11%, transparent);
  color: #075985;
  font-size: 0.6rem;
  font-weight: 800;
  white-space: nowrap;
}

.pick__tag--muted {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.pick__tag--hard {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

/* ---- Section editor --------------------------------------------------------------------- */

.secs {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.sedit {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
  padding: 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
}

.sedit.is-locked {
  border-color: color-mix(in srgb, #0284c7 30%, var(--ot-border-soft));
}

.sedit__row {
  display: flex;
  align-items: center;
  gap: 8px;
}

.seg {
  display: inline-flex;
  padding: 3px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
}

.seg__item {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 28px;
  padding: 0 12px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: transparent;
  color: var(--ot-text-muted);
  font: inherit;
  font-size: 0.68rem;
  font-weight: 800;
  cursor: pointer;
}

.seg__item.is-on {
  background: var(--ot-surface);
  color: #075985;
  box-shadow: var(--ot-shadow-xs);
}

.seg__item:disabled {
  cursor: not-allowed;
}

.seg__item:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sedit__lock {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 0.64rem;
  font-weight: 700;
  color: #0369a1;
}

.sedit__remove {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  margin-inline-start: auto;
  border: none;
  border-radius: 8px;
  background: transparent;
  color: var(--ot-text-faint);
  font-size: 12px;
  cursor: pointer;
}

.sedit__remove:hover:not(:disabled) {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.sedit__remove:disabled {
  cursor: not-allowed;
  opacity: 0.4;
}

.sedit__remove:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sedit__facts {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 14px;
  margin: 0;
  font-size: 0.68rem;
  font-weight: 700;
  color: var(--ot-text-muted);
}

.sedit__facts span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.flag {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  margin: 0;
  padding: 7px 10px;
  border-radius: var(--ot-r-md);
  font-size: 0.68rem;
  font-weight: 700;
  line-height: 1.45;
}

.flag--hard {
  background: color-mix(in srgb, var(--ot-danger) 9%, transparent);
  color: #be123c;
}

.flag--warn {
  background: color-mix(in srgb, var(--ot-amber) 12%, transparent);
  color: #92400e;
}

.teachers {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 8px;
}

.teachers__chosen {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.tchip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  max-width: 100%;
  height: 28px;
  padding-inline: 10px 4px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font-size: 0.68rem;
  font-weight: 700;
  color: var(--ot-text);
}

.tchip.is-off {
  color: var(--ot-text-muted);
  border-style: dashed;
}

.tchip.is-over {
  border-color: color-mix(in srgb, var(--ot-danger) 35%, var(--ot-border));
}

.tchip__lock {
  font-size: 9px;
  color: #0369a1;
}

.tchip__name {
  min-width: 0;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.tchip__tag {
  padding: 1px 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.58rem;
  font-weight: 800;
}

.tchip.is-over .tchip__tag {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.tchip__remove {
  display: grid;
  place-items: center;
  width: 20px;
  height: 20px;
  border: none;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 12px;
  cursor: pointer;
}

.tchip__remove:hover:not(:disabled) {
  background: color-mix(in srgb, var(--ot-danger) 14%, transparent);
  color: #be123c;
}

.tchip__remove:disabled {
  cursor: not-allowed;
  opacity: 0.35;
}

.teachers__add {
  justify-self: start;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 30px;
  padding: 0 12px;
  border: 1px dashed color-mix(in srgb, #0284c7 45%, var(--ot-border));
  border-radius: var(--ot-r-pill);
  background: transparent;
  color: #075985;
  font: inherit;
  font-size: 0.68rem;
  font-weight: 800;
  cursor: pointer;
}

.teachers__add:hover {
  background: color-mix(in srgb, #0284c7 7%, transparent);
}

.teachers__add:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.picker {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  overflow: hidden;
}

.secs__add {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-top: 12px;
}

.addbtn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 34px;
  padding: 0 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  cursor: pointer;
}

.addbtn:hover:not(:disabled) {
  border-color: color-mix(in srgb, #0284c7 45%, var(--ot-border));
  color: #075985;
}

.addbtn:disabled {
  cursor: not-allowed;
  opacity: 0.5;
}

.addbtn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ce__empty {
  margin: 0;
  padding: 18px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-lg);
  text-align: center;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

/* ---- Notices ------------------------------------------------------------------------------ */

.ce__notice {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 12px 0 0;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  line-height: 1.5;
}

.ce__notice i {
  margin-top: 2px;
  font-size: 12px;
}

.ce__notice--hard {
  background: color-mix(in srgb, var(--ot-danger) 10%, transparent);
  color: #be123c;
}

.ce__notice--warn {
  background: color-mix(in srgb, var(--ot-amber) 13%, transparent);
  color: #92400e;
}

.ce__notice--info {
  background: color-mix(in srgb, #0284c7 10%, transparent);
  color: #075985;
}

/* ---- Foot ------------------------------------------------------------------------------- */

.ce__foot {
  flex: none;
  padding: 12px 22px;
  border-top: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
}

.ce__foot-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.ce__foot-row--warn {
  flex-wrap: wrap;
}

.ce__status {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.ce__error {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  color: #be123c;
  line-height: 1.45;
}

.ce__dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #0284c7;
  animation: pulse 1.7s var(--ot-ease-in-out) infinite;
}

@keyframes pulse {
  50% {
    opacity: 0.35;
  }
}

.ce__foot-actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

@media (max-width: 480px) {
  .ce__foot-row {
    flex-wrap: wrap;
  }

  .ce__foot-actions {
    margin-inline-start: auto;
  }
}

/* ---- Motion ----------------------------------------------------------------------------- */

.drawer-enter-active .ce__panel,
.drawer-leave-active .ce__panel {
  transition: transform var(--ot-d-base) var(--ot-ease-out);
}

.drawer-enter-active .ce__scrim,
.drawer-leave-active .ce__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-from .ce__panel,
.drawer-leave-to .ce__panel {
  transform: translateX(100%);
}

html[dir='rtl'] .drawer-enter-from .ce__panel,
html[dir='rtl'] .drawer-leave-to .ce__panel {
  transform: translateX(-100%);
}

.drawer-enter-from .ce__scrim,
.drawer-leave-to .ce__scrim {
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
  .ce__orb,
  .ce__dot {
    animation: none;
  }

  .drawer-enter-active .ce__panel,
  .drawer-leave-active .ce__panel {
    transition: none;
  }
}
</style>
