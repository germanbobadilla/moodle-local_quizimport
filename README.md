# Quiz import (local_quizimport)

Lets an editing teacher import **only quizzes** from another course into the current one, with
the question categories those quizzes use. Nothing else from the other course is copied, and no
student data.

Moodle 4.5 and 5.x.

## Using it

Teachers get a step-by-step guide with screenshots inside the plugin (`guide.php`, linked as
"New here? Read the step-by-step guide" on the import pages), and a guided tour of the quiz
selection page the first time they reach it. The tour is a Moodle user tour (`db/tour.json`),
installed with the plugin; admins can edit or disable it in Site administration › Appearance ›
User tours. Its screenshots live in `pix/guide/`.

Course → **More → Import quizzes**:

1. Choose the course to import from. The list shows courses where the teacher can back up
   content (`moodle/backup:backuptargetimport`, as an editing teacher can) that have quizzes.
2. Tick the quizzes. Each one shows how many questions it would bring in each mode, and a box
   below keeps the running total for what is ticked. A category shared by two quizzes is counted
   once.
3. Choose what to bring, if the site allows it, and import. The box also shows how long the import
   should take.

The import runs in the background (a Moodle ad hoc task, on the next cron run), so the teacher
doesn't wait on the page. They go back to the import page, which lists the course's recent imports
with their status: queued or running with the time left, finished with each quiz's results, or
failed with the reason. When it finishes, they get a Moodle notification (and an email if their
notification preferences allow it) with a link to the results.

When the total passes the site's large-import limit, the form warns that it is a large import. With "Whole categories", the warning also explains that this mode brings every
question in each category, however few the quiz uses.

### Quizzes and questions already in the course

- **Questions already in the course are not copied again.** The new quiz uses the ones there.
  A question counts as already there when it has the same origin (Moodle's question stamp) or the
  same type, name and text, in one of the course's shared banks (the course bank in 4.5, question
  bank activities in 5.x). The same goes for a random question's category: an existing category
  with the same origin, or the same name and questions in common, is used, and only the questions
  it lacks are added.
- **A quiz already in the course** (imported before by this plugin, or a quiz with the same
  questions under any name) is marked "Already in this course as …" and left unticked. Ticking it
  imports it anyway as a **separate copy**: every question is copied, under a new category named
  "Quiz name (copy, date)", and the quiz already there is not touched.
- Questions in a 5.x quiz's own question bank belong to that quiz alone, so they are always
  copied.

### What comes with each quiz

| Mode | Brings |
| --- | --- |
| **Only the questions the quiz uses** | Each question the quiz uses, in a copy of its category. A category with 20 questions where the quiz uses 2 arrives with those 2. |
| **Whole categories** | Every question in each category the quiz uses. |

In both modes, a **random question** brings every question in its category, plus the
subcategories when the slot includes them, so the quiz keeps working. Category paths are kept:
a subcategory arrives under a copy of its parent.

Where the questions land:

- Questions from the quiz's own question bank (5.x) stay in the copied quiz's bank.
- Questions from a shared bank outside the course land in a question bank activity in the target
  course with the same name, reused by later imports (5.x).
- In 4.5, those questions land in the course question bank.

## Site settings

Site administration → Plugins → Local plugins → Quiz import:

- **Enable quiz import**: shows the menu entry.
- **What to bring by default**: either "Only the questions the quiz uses" or "Whole categories".
- **Large import warning**: the number of questions above which teachers are warned (300 by
  default).
- **Teachers choose what to bring**: when off, every import uses the default.

- **Roles that can import quizzes**: people with any of these roles in a course see "Import
  quizzes" there and can import from the other courses where they have one of them, whatever the
  role's capabilities. Defaults to the editing teacher and manager roles. When a role lacks
  Moodle's own backup and restore permissions, backup and restore run as the main site
  administrator; the person who imported is still the one recorded and notified. With no role
  chosen, access follows the capability `local/quizimport:import` (course level) together with
  Moodle's `moodle/restore:restoretargetimport`.

Site administrators can always import.

## How it works

Each quiz is copied with Moodle's backup and restore, the way "Duplicate" copies an activity, so
every question type and its files come across. A quiz backup brings more or less than the modes
ask for: 4.5 includes the whole course bank, and 5.x keeps pointing at shared banks. So after the
restore the importer:

1. **Localises:** it copies into the target course any question the copy still uses from
   elsewhere (through Moodle XML), and repoints the quiz's slots to the copies.
2. **Completes:** categories that come whole get the questions the backup left out.
3. **Trims:** it deletes questions the restore created that the mode doesn't ask for, then the
   categories and (5.x) question banks it created that ended up empty.

Only rows created by the import, in the target course, are ever deleted. Because the importer
tells its own rows apart by id, only one import runs in a course at a time (a lock); a second one
waits a minute and tries again. Each import is logged as a "Quizzes imported" event in the target
course.

### Time estimates

An import is estimated at 4 seconds per quiz plus a rate per question, plus up to a minute for
cron to pick it up. The rate starts at 0.25 seconds per question and is then learnt from the last
20 finished imports on the site, once they add up to 50 questions or more, so estimates follow the
server's real speed.

## Limits

- Questions copied through Moodle XML need a question type that supports XML export. All core
  types do. If one can't be copied, the result lists a warning.
- A slot pinned to a specific version of a question that came from outside the course uses the
  latest version of the copy.
- Imports need cron running. Without it, they stay queued.
- If a teacher adds questions to the target course's banks while an import into that course is
  running, the import may treat them as its own and delete them if the mode doesn't need them.
  Imports are short, but avoid editing the target bank during one.
