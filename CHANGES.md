# Changes

## 0.8.1 (2026-12-29)

- A quiz is always imported into a new category. If the course already has a category with that
  name, it is left as it is and the new one gets a number: "Week 3 (2)". Quizzes given the same
  name in one import still share a category.
- Fixed: a question already in the target course with the same name and text was used even when
  its answers or settings were different, so an imported quiz could show numbered choices and
  "Select one:" when the original did not. A question is now reused only when its content,
  answers, feedback and display settings are all the same.

## 0.8.0 (2026-12-10)

- A capability for each feature: import, whole categories, choosing what to bring, renaming
  categories, importing a copy of a quiz already in the course, and large imports. Who can do
  what is set in the role definitions, like any Moodle capability.
- Each quiz's questions go into a category of its own in the target course, named in a box
  next to the quiz (the quiz's name, or a numbered name such as "Week 3").
- README in the format of the Moodle Plugins directory.

## 0.5.0 (2026-11-03)

- First release: import only the quizzes a teacher ticks from another course, with only the
  questions they use or with whole categories. Imports run in the background, with progress,
  an estimated time and a notification when they finish. A step-by-step guide and a guided
  tour are included.
