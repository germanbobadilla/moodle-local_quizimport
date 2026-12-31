# Changes

## 0.8.4 (2026-12-31)

- Fixed (Moodle 4.5): two quizzes from different courses with the same name, imported in one job
  with "Category per quiz", shared one category in the course bank, so a quiz drawing at random
  could get the other quiz's questions. Each quiz now gets a category of its own ("Week 3 (2)" for
  the second), as on 5.x.
- Fixed (Moodle 4.5): random questions of a quiz that used another quiz's question bank pointed at
  the source course's bank after the import, though their category had been copied.
- Tested with the full test suite on Moodle 4.5 and 5.3.

## 0.8.3 (2026-12-30)

- Every quiz is imported the same way, wherever its questions are: on Moodle 5.x they go into a
  category in the copied quiz's own bank. An import never adds a question bank activity to the
  course, even when the questions come from a shared bank. On Moodle 4.5 they still go to the
  course bank.
- Because each copy keeps its own questions, importing a quiz again on 5.x brings its own copy
  of the questions, and quizzes given the same category name each get that category in their own
  bank.
- Tested on the RC 240 template (17 quizzes in one job, questions in a shared bank and in a
  quiz's own bank) and with tests for a 16-quiz job and quizzes using both kinds of bank.

## 0.8.2 (2026-12-30)

- An imported quiz is checked before it counts as done: each of its question slots must reach
  questions in the target course, and each random slot's category must hold enough questions.
  A copy that fails the check is removed and the quiz shows as not imported, with how many slots
  were missing questions. Before, such a quiz could show "Finished" with 0 questions.
- Fixed: a quiz that used questions kept in another quiz's own bank (Moodle 5.x) could not be
  imported. Those questions now go into the copied quiz's own bank; no question bank activity
  is made for them.
- In "Only the questions the quiz uses", questions in the copied quiz's own bank that it does not
  use are removed too. Moodle's restore brings the source quiz's own bank whole.
- Tests for several quizzes imported in one job, with questions in a shared bank, in each quiz's
  own bank, in duplicated quizzes, in another quiz's bank, and mixed.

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
