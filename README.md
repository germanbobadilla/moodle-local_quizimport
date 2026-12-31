# Quiz Import

**Quiz Import** is a Moodle local plugin that lets an editing teacher import **only quizzes**
from another course into the current one, with the questions those quizzes use. Nothing else
from the other course is copied, and no student data.

## Description

Moodle's course import brings whole activities and whole question banks. Quiz Import brings
just the quizzes a teacher ticks, and lets them choose how much of each question category comes
with them:

| Mode | Brings |
| --- | --- |
| **Only the questions the quiz uses** | Each question the quiz uses. A category with 20 questions where the quiz uses 2 arrives with those 2. |
| **Whole categories** | Every question in each category the quiz uses. |

In both modes, a random question brings every question in its category (and its subcategories,
when the quiz draws from them too), so the quiz still works.

Each quiz's questions go into a category of their own in the target course, named in a box next
to the quiz ("Week 3", or the quiz's name) and keeping the arrangement they had in the other
course. If that name is already taken, a new category with a number is made ("Week 3 (2)"). A quiz
that is already in the course is left unticked, or imported as a separate copy if the teacher
ticks it.

Quizzes arrive as they are in the other course: timing, dates, password, review options, marks
and question behaviour, and each question's answers, feedback and display settings (such as "No
numbering" and "Show standard instructions").

Imports run in the background. Teachers see a running total of questions and an estimated time
before they import, follow progress on the import page, and get a notification when it finishes.
A step-by-step guide with screenshots and a guided tour are included.

## Requirements

* Moodle 4.5 LTS to 5.3 LTS.
* Cron running. Imports are ad hoc tasks and stay queued without it.

## Installation

### Installing via uploaded ZIP file

1. Log in to your Moodle site as an admin and go to *Site administration > Plugins > Install
   plugins*.
2. Upload the ZIP file with the plugin code.
3. Check the plugin validation report and finish the installation.

### Installing manually

Put the contents of this repository in:

* `local/quizimport` on Moodle 4.5 and 5.0;
* `public/local/quizimport` on Moodle 5.1 and later.

For example, on Moodle 5.1 or later:

```sh
git clone https://github.com/germanbobadilla/moodle-local_quizimport.git public/local/quizimport
```

Then log in as an admin and go to *Site administration > Notifications* to complete the
installation, or run:

```sh
php admin/cli/upgrade.php
```

See <https://docs.moodle.org/en/Installing_plugins> for more help with installing plugins.

## Usage

In a course, go to *More > Import quizzes*:

1. **Choose the course to import from.** The list shows the other courses with quizzes where your
   role can import quizzes.
2. **Tick the quizzes.** Each one shows how many questions it would bring in each mode. A box
   below keeps the running total for what is ticked (a category shared by two quizzes is counted
   once), with the estimated time. It turns yellow when the import passes the site's
   large-import limit, or red, blocking the import, for people who may not go over it.
3. **Name each quiz's category.** The box next to each quiz is filled in from the site setting and
   can be changed by people who may rename categories.
4. **Choose what to bring**, if your role allows it, and click *Import selected quizzes*.

The import page lists the course's recent imports: queued or running with the time left,
finished with each quiz's results, or failed with the reason. When an import finishes, the
teacher gets a Moodle notification (and an email, if their preferences allow it) with a link to
the results.

Teachers new to the plugin can open the step-by-step guide ("New here? Read the step-by-step
guide" on the import pages). A guided tour runs the first time they reach the quiz selection
page. It is a Moodle user tour, so admins can edit or turn it off in *Site administration >
Appearance > User tours*.

### Where the questions go

Each quiz's questions go into a new category inside the bank's default category ("Default for
..."; made again first if the course lost it):

* A quiz that uses one category gets it under the new name.
* A quiz that uses a category with subcategories, or several sibling categories, gets them inside
  the new category, with their own names.
* If a category with that name already exists there, it is not touched: a new one is made with a
  number after the name, "Week 3 (2)".
* Quizzes given the same name in one import share the new category.

Which bank they go into:

* Questions from the quiz's own question bank (Moodle 5.0 and later) stay in the copied quiz's
  bank, and so do questions it uses from another quiz's own bank.
* Questions from a shared bank outside the course go to a question bank activity in the target
  course with the same name, reused by later imports (Moodle 5.0 and later).
* On Moodle 4.5, they go to the course question bank.

### Questions and quizzes already in the course

* **Questions already in the course are not touched.** The new quiz gets its own questions, in its
  own category, exactly as they are in the other course.
* **A quiz already in the course** (imported before, or a quiz with the same questions under any
  name) is marked "Already in this course as ..." and left unticked. If the teacher ticks it, it
  comes as a separate copy: every question is copied, into a new category of its own, and the
  quiz already there is not touched. The two quizzes have the same name until one is renamed.
* **A quiz with the same questions but other answers or settings** does not count as already in the
  course. For example, a copy brought by an `.imscc` file can have numbered choices when the
  original has none.
* Questions in a quiz's own question bank (Moodle 5.0 and later) belong to that quiz alone, so
  they are always copied.

## Settings

Settings are in *Site administration > Plugins > Local plugins > Quiz import*. They apply to
everyone; who can do what is set in the role definitions (see [Capabilities](#capabilities)).

| Setting | Default | Description |
| --- | --- | --- |
| Enable quiz import | On | Shows *Import quizzes* in the course menu to people whose role can import quizzes. |
| What to bring by default | Only the questions the quiz uses | The option selected first, and the one always used by people whose role can't choose. |
| Large import warning | 300 | The number of questions above which teachers are warned. For people whose role can't make large imports, it is a limit. |
| Name of each quiz's category | The quiz's name | What the name box next to each quiz is filled in with: the quiz's name, or a numbered name. |
| Numbered name | Week # | The pattern for numbered names, with # for the number. |

## Capabilities

Who can import quizzes, and what they can do, is set for each role in *Site administration >
Users > Permissions > Define roles*, under "Quiz import", and can be overridden in a category or
course like any Moodle capability. Site administrators can always do everything.

| Capability | Default roles | Description |
| --- | --- | --- |
| `local/quizimport:import` | Editing teacher, Manager | Import quizzes into a course, from the other courses where the user has it too. If the role lacks Moodle's own backup and restore permissions, the copy runs as the main site administrator; the person who imported is still the one recorded and notified. |
| `local/quizimport:wholecategories` | Manager | Bring whole categories. Without it, people bring only the questions the quizzes use. |
| `local/quizimport:choosemode` | Editing teacher, Manager | Choose what to bring on each import. Only counts with whole categories; without it, the site's default is used. |
| `local/quizimport:renamecategory` | Editing teacher, Manager | Change the name of each quiz's category. Without it, the proposed name is used. |
| `local/quizimport:importcopy` | Editing teacher, Manager | Import a quiz already in the course as a separate copy. Without it, those quizzes can't be ticked. |
| `local/quizimport:largeimport` | Editing teacher, Manager | Import more questions than the large-import warning. Without it, the warning is a limit. |

## How it works

Each quiz is copied with Moodle's backup and restore, the way *Duplicate* copies an activity, so
every question type and its files come across. A quiz backup brings more or less than the modes
ask for (Moodle 4.5 includes the whole course bank, and 5.0 and later keep pointing at shared
banks), so after the restore the importer:

1. **Localises:** copies into the target course any question the quiz still uses from elsewhere
   (through Moodle XML), and points the quiz's slots at the copies.
2. **Completes:** adds the questions the backup left out of categories that come whole.
3. **Trims:** deletes the questions the restore created that the mode doesn't ask for, then the
   categories and question banks it created that ended up empty.

Only records the import created, in the target course, are ever deleted. Only one import runs in
a course at a time; a second one waits a minute and tries again. Each import is logged as a
"Quizzes imported" event in the target course.

The time estimate is 4 seconds per quiz plus a rate per question, plus up to a minute for cron to
pick the import up. The rate starts at 0.25 seconds per question and is then learnt from the last
20 finished imports on the site, once they add up to 50 questions or more.

## Limitations

* Access restrictions and links that point at other activities in the source course don't work in
  the target course, because those activities are not copied. Check *Restrict access* and the
  dates after importing.
* Questions copied through Moodle XML need a question type that supports XML export. All core
  types do. If one can't be copied, the results list a warning.
* A slot pinned to a specific version of a question from outside the course uses the latest
  version of the copy.
* Questions deleted from the bank while a quiz still uses them are hidden in Moodle. The ones a
  quiz uses come with it and are visible in the target course's bank; other hidden questions are
  left behind.
* The parts of a cloze (embedded answers) question follow their question; they are never counted
  or copied on their own.
* If a teacher adds questions to the target course's banks while an import into that course is
  running, the import may treat them as its own and delete them when the mode doesn't need them.
  Avoid editing the target bank during an import.

## Privacy

The plugin stores, for each import, the user who started it, the courses and quizzes involved and
the results. It implements Moodle's Privacy API, so this data is included in data exports and
deletion requests.

## Support

Please use the [GitHub issue tracker](https://github.com/germanbobadilla/moodle-local_quizimport/issues)
to report bugs or request features.

## License

2026 German Bobadilla, MA

This program is free software: you can redistribute it and/or modify it under the terms of the
GNU General Public License as published by the Free Software Foundation, either version 3 of the
License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without
even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
[GNU General Public License](https://www.gnu.org/licenses/gpl-3.0.html) for more details.
