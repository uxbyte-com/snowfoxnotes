#!/usr/bin/env node
/**
 * Writes resources/templates/de.json and en.json – the templates that ship
 * with Snowfox Notes – from the list below, both languages side by side so
 * they stay in step. Change a template here, not in the JSON: npm run templates
 *
 * Instances that added a template see "Neue Fassung" once its content here
 * changes (App\Services\Notes\TemplatePackages::builtIn).
 */
import fs from 'fs'

/**
 * Text in a template literal, indented for reading here – the common indent
 * goes. Not called `md`: Prettier would format it as Markdown and squeeze the
 * empty lines left for writing.
 */
const lines = (strings, ...values) => {
  const text = String.raw({ raw: strings }, ...values)
    .replace(/^\n/, '')
    .replace(/\n\s*$/, '')
  const indent = Math.min(
    ...text
      .split('\n')
      .filter((l) => l.trim())
      .map((l) => l.match(/^ */)[0].length),
  )
  return text
    .split('\n')
    .map((l) => l.slice(indent))
    .join('\n')
}

const CAT = {
  journal: { de: 'Journaling', en: 'Journaling' },
  work: { de: 'Arbeit', en: 'Work' },
  learn: { de: 'Lernen', en: 'Learning' },
  life: { de: 'Persönlich', en: 'Personal' },
}

const REPEAT = {
  de: (what) => lines`
    ## Wiederholen

    - [ ] ${what} – morgen >{{iso+1}}
    - [ ] ${what} – in drei Tagen >{{iso+3}}
    - [ ] ${what} – in einer Woche >{{iso+7}}
    - [ ] ${what} – in drei Wochen >{{iso+21}}`,
  en: (what) => lines`
    ## Review

    - [ ] ${what} – tomorrow >{{iso+1}}
    - [ ] ${what} – in three days >{{iso+3}}
    - [ ] ${what} – in a week >{{iso+7}}
    - [ ] ${what} – in three weeks >{{iso+21}}`,
}

const card = {
  de: (q = 'Frage oder Begriff', a = 'Antwort oder Erklärung') => `> [!spoiler]- ${q}\n> ${a}`,
  en: (q = 'Question or term', a = 'Answer or explanation') => `> [!spoiler]- ${q}\n> ${a}`,
}

const TEMPLATES = [
  /* ---------------- Journaling ---------------- */
  {
    key: 'tagebuch',
    category: CAT.journal,
    name: { de: 'Tagebuch', en: 'Journal' },
    description: {
      de: 'Ein Eintrag pro Tag: Stimmung, Dankbarkeit, was war – und versteckte Fragen für Tage, an denen nichts kommt.',
      en: 'One entry a day: mood, gratitude, what happened – and hidden prompts for days when nothing comes.',
    },
    folder: { de: 'Journal/{{jahr}}', en: 'Journal/{{jahr}}' },
    title: { de: '{{wochentag}}, {{datum}}', en: '{{wochentag}}, {{datum}}' },
    tags: { de: ['journal'], en: ['journal'] },
    markdown: {
      de: lines`
        **Stimmung:** /10 · **Energie:** /10 · **Schlaf:** h

        ## Drei Dinge, für die ich dankbar bin

        1.
        2.
        3.

        ## Was heute war



        ## Was mich beschäftigt



        > [!spoiler]- Fragen, wenn dir nichts einfällt
        > - Worüber habe ich heute gelacht?
        > - Was hat mich Kraft gekostet – und was hat mir Kraft gegeben?
        > - Was habe ich heute gelernt, über die Welt oder über mich?
        > - Was würde ich anders machen, wenn ich den Tag noch einmal hätte?
        > - Wem könnte ich morgen eine Freude machen?

        ## Morgen will ich

        - [ ] `,
      en: lines`
        **Mood:** /10 · **Energy:** /10 · **Sleep:** h

        ## Three things I am grateful for

        1.
        2.
        3.

        ## What happened today



        ## What is on my mind



        > [!spoiler]- Prompts for when nothing comes
        > - What made me laugh today?
        > - What drained me – and what gave me energy?
        > - What did I learn today, about the world or about myself?
        > - What would I do differently if I had the day again?
        > - Whom could I make happy tomorrow?

        ## Tomorrow I want to

        - [ ] `,
    },
  },
  {
    key: 'tagesplan',
    category: CAT.journal,
    name: { de: 'Tagesplanung', en: 'Daily plan' },
    description: {
      de: 'Die drei wichtigsten Dinge zuerst, dann der Tag in Stunden – und abends ein kurzer Blick zurück.',
      en: 'The three most important things first, then the day by the hour – and a short look back in the evening.',
    },
    title: { de: 'Plan für {{wochentag}}, {{datum}}', en: 'Plan for {{wochentag}}, {{datum}}' },
    tags: { de: ['plan'], en: ['plan'] },
    markdown: {
      de: lines`
        ## Die drei wichtigsten Dinge

        Wenn nur das klappt, war es ein guter Tag.

        - [ ]
        - [ ]
        - [ ]

        ## Der Tag

        | Zeit | Was |
        | --- | --- |
        | 08:00 |  |
        | 09:00 |  |
        | 10:00 |  |
        | 11:00 |  |
        | 12:00 | Mittag |
        | 13:00 |  |
        | 14:00 |  |
        | 15:00 |  |
        | 16:00 |  |
        | 17:00 |  |

        ## Nebenbei erledigen

        - [ ]
        - [ ]

        ## Notizen



        ## Am Abend

        - **Geschafft:**
        - **Auf morgen verschoben:**
        - **Das nehme ich mit:** `,
      en: lines`
        ## The three most important things

        If only these work out, it was a good day.

        - [ ]
        - [ ]
        - [ ]

        ## The day

        | Time | What |
        | --- | --- |
        | 08:00 |  |
        | 09:00 |  |
        | 10:00 |  |
        | 11:00 |  |
        | 12:00 | Lunch |
        | 13:00 |  |
        | 14:00 |  |
        | 15:00 |  |
        | 16:00 |  |
        | 17:00 |  |

        ## On the side

        - [ ]
        - [ ]

        ## Notes



        ## In the evening

        - **Done:**
        - **Moved to tomorrow:**
        - **What I take away:** `,
    },
  },
  {
    key: 'wochenrueckblick',
    category: CAT.journal,
    name: { de: 'Wochenrückblick', en: 'Weekly review' },
    description: {
      de: 'Einmal pro Woche: was war, was bleibt, welche Gewohnheiten gehalten haben – und die Erinnerung an den nächsten Rückblick.',
      en: 'Once a week: what happened, what stays, which habits held – and a reminder for the next review.',
    },
    folder: { de: 'Journal/{{jahr}}', en: 'Journal/{{jahr}}' },
    title: { de: 'Woche {{kw}} – Rückblick', en: 'Week {{kw}} – review' },
    tags: { de: ['journal', 'woche'], en: ['journal', 'week'] },
    markdown: {
      de: lines`
        **{{datum-6}} bis {{datum}}** · **Die Woche in einer Zahl:** /10

        ## Höhepunkte

        -
        -

        ## Geschafft

        - [x]

        ## Was nicht geklappt hat – und warum



        ## Was ich gelernt habe



        ## Gewohnheiten

        | Gewohnheit | Mo | Di | Mi | Do | Fr | Sa | So |
        | --- | --- | --- | --- | --- | --- | --- | --- |
        | Bewegung |  |  |  |  |  |  |  |
        | Lesen |  |  |  |  |  |  |  |
        | Früh schlafen |  |  |  |  |  |  |  |

        ## Nächste Woche

        **Das Wichtigste:**

        - [ ]
        - [ ]
        - [ ] Wochenrückblick schreiben >{{iso+7}}`,
      en: lines`
        **{{datum-6}} to {{datum}}** · **The week in one number:** /10

        ## Highlights

        -
        -

        ## Done

        - [x]

        ## What did not work – and why



        ## What I learned



        ## Habits

        | Habit | Mon | Tue | Wed | Thu | Fri | Sat | Sun |
        | --- | --- | --- | --- | --- | --- | --- | --- |
        | Exercise |  |  |  |  |  |  |  |
        | Reading |  |  |  |  |  |  |  |
        | Early night |  |  |  |  |  |  |  |

        ## Next week

        **What matters most:**

        - [ ]
        - [ ]
        - [ ] Write the weekly review >{{iso+7}}`,
    },
  },
  {
    key: 'monatsrueckblick',
    category: CAT.journal,
    name: { de: 'Monatsrückblick', en: 'Monthly review' },
    description: {
      de: 'Der Monat in einem Satz, ein paar Zahlen, die schönsten Momente und wie es mit den Zielen steht.',
      en: 'The month in one sentence, a few numbers, the best moments and where the goals stand.',
    },
    folder: { de: 'Journal/{{jahr}}', en: 'Journal/{{jahr}}' },
    title: { de: '{{monat}} {{jahr}} – Rückblick', en: '{{monat}} {{jahr}} – review' },
    tags: { de: ['journal', 'monat'], en: ['journal', 'month'] },
    markdown: {
      de: lines`
        ## Der Monat in einem Satz



        ## In Zahlen

        | Was | Wie viel |
        | --- | --- |
        | Bücher gelesen |  |
        | Sport, Einheiten |  |
        | Abende ohne Bildschirm |  |
        | Gespart |  |

        ## Die schönsten Momente

        -
        -
        -

        ## Was ich losgelassen habe



        ## Meine Ziele

        | Ziel | Wie weit | Nächster Schritt |
        | --- | --- | --- |
        |  |  |  |
        |  |  |  |

        ## Im nächsten Monat

        - [ ]
        - [ ]
        - [ ] Monatsrückblick schreiben >{{iso+30}}`,
      en: lines`
        ## The month in one sentence



        ## In numbers

        | What | How much |
        | --- | --- |
        | Books read |  |
        | Workouts |  |
        | Evenings without a screen |  |
        | Saved |  |

        ## The best moments

        -
        -
        -

        ## What I let go of



        ## My goals

        | Goal | How far | Next step |
        | --- | --- | --- |
        |  |  |  |
        |  |  |  |

        ## Next month

        - [ ]
        - [ ]
        - [ ] Write the monthly review >{{iso+30}}`,
    },
  },
  {
    key: 'jahresziele',
    category: CAT.journal,
    name: { de: 'Jahresziele', en: 'Goals for the year' },
    description: {
      de: 'Ziele für jeden Lebensbereich, mit Grund und erstem Schritt – und drei Termine im Kalender, um nachzusehen.',
      en: 'Goals for every part of life, with a reason and a first step – and three days in the calendar to check on them.',
    },
    folder: { de: 'Journal/{{jahr}}', en: 'Journal/{{jahr}}' },
    title: { de: 'Ziele {{jahr}}', en: 'Goals {{jahr}}' },
    tags: { de: ['ziele'], en: ['goals'] },
    markdown: {
      de: lines`
        ## Mein Jahr in einem Wort



        ## Ziele

        | Bereich | Ziel | Warum es mir wichtig ist | Erster Schritt | Bis |
        | --- | --- | --- | --- | --- |
        | Gesundheit |  |  |  |  |
        | Arbeit |  |  |  |  |
        | Menschen |  |  |  |  |
        | Geld |  |  |  |  |
        | Lernen |  |  |  |  |
        | Freizeit |  |  |  |  |

        ## Woran ich am Ende merke, dass es ein gutes Jahr war



        ## Was ich nicht mehr tun will

        -

        ## Nachsehen

        - [ ] Ziele ansehen – nach drei Monaten >{{iso+91}}
        - [ ] Ziele ansehen – Halbzeit >{{iso+182}}
        - [ ] Ziele ansehen – nach neun Monaten >{{iso+273}}`,
      en: lines`
        ## My year in one word



        ## Goals

        | Area | Goal | Why it matters to me | First step | By |
        | --- | --- | --- | --- | --- |
        | Health |  |  |  |  |
        | Work |  |  |  |  |
        | People |  |  |  |  |
        | Money |  |  |  |  |
        | Learning |  |  |  |  |
        | Leisure |  |  |  |  |

        ## How I will know at the end that it was a good year



        ## What I no longer want to do

        -

        ## Check in

        - [ ] Look at the goals – after three months >{{iso+91}}
        - [ ] Look at the goals – halfway >{{iso+182}}
        - [ ] Look at the goals – after nine months >{{iso+273}}`,
    },
  },
  {
    key: 'gewohnheiten',
    category: CAT.journal,
    name: { de: 'Gewohnheiten', en: 'Habit tracker' },
    description: {
      de: 'Vier Wochen, vier Gewohnheiten, ein Haken pro Tag – und Platz für das, was geholfen hat.',
      en: 'Four weeks, four habits, one tick a day – and room for what helped.',
    },
    folder: { de: 'Journal/{{jahr}}', en: 'Journal/{{jahr}}' },
    title: { de: 'Gewohnheiten ab {{datum}}', en: 'Habits from {{datum}}' },
    tags: { de: ['gewohnheiten'], en: ['habits'] },
    markdown: {
      de: [
        'Ein ✓ in die Zelle, wenn es geklappt hat. Die Gewohnheiten links kannst du umbenennen.',
        '',
        ...[0, 7, 14, 21].flatMap((offset) => [
          `## Woche ${offset / 7 + 1} · ab {{datum-kurz${offset ? '+' + offset : ''}}}`,
          '',
          '| Gewohnheit | Mo | Di | Mi | Do | Fr | Sa | So |',
          '| --- | --- | --- | --- | --- | --- | --- | --- |',
          '| Zwei Liter trinken |  |  |  |  |  |  |  |',
          '| Spazieren gehen |  |  |  |  |  |  |  |',
          '| 20 Minuten lesen |  |  |  |  |  |  |  |',
          '| Kein Handy nach 22 Uhr |  |  |  |  |  |  |  |',
          '',
        ]),
        '## Was geholfen hat',
        '',
        '',
        '',
        '- [ ] Bilanz ziehen: Was bleibt? >{{iso+28}}',
      ].join('\n'),
      en: [
        'A ✓ in the cell when it worked. Rename the habits on the left as you like.',
        '',
        ...[0, 7, 14, 21].flatMap((offset) => [
          `## Week ${offset / 7 + 1} · from {{datum-kurz${offset ? '+' + offset : ''}}}`,
          '',
          '| Habit | Mon | Tue | Wed | Thu | Fri | Sat | Sun |',
          '| --- | --- | --- | --- | --- | --- | --- | --- |',
          '| Drink two litres |  |  |  |  |  |  |  |',
          '| Go for a walk |  |  |  |  |  |  |  |',
          '| Read for 20 minutes |  |  |  |  |  |  |  |',
          '| No phone after 10 pm |  |  |  |  |  |  |  |',
          '',
        ]),
        '## What helped',
        '',
        '',
        '',
        '- [ ] Take stock: what stays? >{{iso+28}}',
      ].join('\n'),
    },
  },

  /* ---------------- Work ---------------- */
  {
    key: 'meeting',
    category: CAT.work,
    name: { de: 'Meeting-Protokoll', en: 'Meeting minutes' },
    description: {
      de: 'Ziel, Tagesordnung, Beschlüsse – und Aufgaben, die gleich mit Termin im Kalender stehen.',
      en: 'Goal, agenda, decisions – and tasks that land in the calendar with a day right away.',
    },
    title: { de: 'Meeting {{datum}}', en: 'Meeting {{datum}}' },
    tags: { de: ['meeting'], en: ['meeting'] },
    markdown: {
      de: lines`
        **Wann:** {{wochentag}}, {{datum}}, {{zeit}} Uhr
        **Dabei:**
        **Protokoll:**

        ## Ziel des Termins

        Was soll am Ende feststehen?

        ## Tagesordnung

        1.
        2.
        3.

        ## Notizen



        ## Beschlüsse

        -

        ## Aufgaben

        - [ ] Wer: was >{{iso+7}}
        - [ ] Wer: was >{{iso+7}}

        ## Offen geblieben

        -

        **Nächster Termin:** `,
      en: lines`
        **When:** {{wochentag}}, {{datum}}, {{zeit}}
        **Present:**
        **Minutes by:**

        ## Goal of the meeting

        What should be settled at the end?

        ## Agenda

        1.
        2.
        3.

        ## Notes



        ## Decisions

        -

        ## Tasks

        - [ ] Who: what >{{iso+7}}
        - [ ] Who: what >{{iso+7}}

        ## Still open

        -

        **Next meeting:** `,
    },
  },
  {
    key: 'einszueins',
    category: CAT.work,
    name: { de: '1:1-Gespräch', en: 'One-on-one' },
    description: {
      de: 'Für regelmäßige Gespräche unter vier Augen: Befinden, Themen beider Seiten, Feedback, Entwicklung, Vereinbartes.',
      en: 'For regular one-to-one talks: how things are, topics from both sides, feedback, growth, agreements.',
    },
    title: { de: '1:1 {{datum}}', en: '1:1 {{datum}}' },
    tags: { de: ['gespräch'], en: ['one-on-one'] },
    markdown: {
      de: lines`
        **Mit:**

        ## Wie geht es dir gerade?



        ## Seit dem letzten Mal

        - [ ] Das Vereinbarte vom letzten Mal durchgehen

        ## Deine Themen

        -

        ## Meine Themen

        -

        ## Feedback

        **Was gut läuft:**
        **Was besser werden kann:**

        ## Entwicklung

        Wohin willst du – und was brauchst du dafür?



        ## Vereinbart

        - [ ]
        - [ ] Nächstes Gespräch vorbereiten >{{iso+14}}`,
      en: lines`
        **With:**

        ## How are you right now?



        ## Since last time

        - [ ] Go through what we agreed last time

        ## Your topics

        -

        ## My topics

        -

        ## Feedback

        **What is going well:**
        **What could be better:**

        ## Growth

        Where do you want to go – and what do you need for it?



        ## Agreed

        - [ ]
        - [ ] Prepare the next one-on-one >{{iso+14}}`,
    },
  },
  {
    key: 'entscheidung',
    category: CAT.work,
    name: { de: 'Entscheidung', en: 'Decision' },
    description: {
      de: 'Eine Entscheidung sauber festhalten: die Frage, die Optionen mit Für und Wider, warum – und wann man nachsieht, ob sie trägt.',
      en: 'Record a decision properly: the question, the options with pros and cons, why – and when to check that it holds.',
    },
    title: { de: 'Entscheidung {{datum}}', en: 'Decision {{datum}}' },
    tags: { de: ['entscheidung'], en: ['decision'] },
    markdown: {
      de: lines`
        **Stand:** offen · **Entscheidet:**  · **Bis:** {{datum+7}}

        ## Die Frage

        In einem Satz: Was ist zu entscheiden?

        ## Warum jetzt?



        ## Die Möglichkeiten

        | Möglichkeit | Dafür | Dagegen | Aufwand |
        | --- | --- | --- | --- |
        | A |  |  |  |
        | B |  |  |  |
        | Nichts tun |  |  |  |

        ## Entschieden

        Wir machen …, weil …

        ## Was daraus folgt

        -

        ## Nachsehen

        - [ ] Hat sich die Entscheidung bewährt? >{{iso+90}}`,
      en: lines`
        **Status:** open · **Decided by:**  · **By:** {{datum+7}}

        ## The question

        In one sentence: what is there to decide?

        ## Why now?



        ## The options

        | Option | For | Against | Effort |
        | --- | --- | --- | --- |
        | A |  |  |  |
        | B |  |  |  |
        | Do nothing |  |  |  |

        ## Decided

        We go with …, because …

        ## What follows from it

        -

        ## Check back

        - [ ] Has the decision held up? >{{iso+90}}`,
    },
  },
  {
    key: 'retro',
    category: CAT.work,
    name: { de: 'Retrospektive', en: 'Retrospective' },
    description: {
      de: 'Gut, schlecht, überraschend – Maßnahmen mit Wer und Bis, und versteckte Fragen für die Moderation.',
      en: 'Good, bad, surprising – actions with who and when, and hidden questions for whoever runs it.',
    },
    title: { de: 'Retro {{datum}}', en: 'Retro {{datum}}' },
    tags: { de: ['retro'], en: ['retro'] },
    markdown: {
      de: lines`
        **Zeitraum:** {{datum-14}} bis {{datum}} · **Dabei:**

        ## Was aus dem letzten Mal geworden ist

        - [ ]

        ## Was lief gut?

        -

        ## Was lief nicht gut?

        -

        ## Was hat uns überrascht?

        -

        ## Ideen

        -

        ## Maßnahmen

        | Was | Wer | Bis |
        | --- | --- | --- |
        |  |  |  |
        |  |  |  |

        - [ ] Maßnahmen in der nächsten Retro ansehen >{{iso+14}}

        > [!spoiler]- Fragen für die Moderation
        > - Was würden wir genau so wieder machen?
        > - Wo haben wir Zeit verloren?
        > - Was hat uns gebremst, das wir selbst ändern können?
        > - Wem wollen wir danken?`,
      en: lines`
        **Period:** {{datum-14}} to {{datum}} · **Present:**

        ## What came of last time

        - [ ]

        ## What went well?

        -

        ## What did not go well?

        -

        ## What surprised us?

        -

        ## Ideas

        -

        ## Actions

        | What | Who | By |
        | --- | --- | --- |
        |  |  |  |
        |  |  |  |

        - [ ] Look at the actions in the next retro >{{iso+14}}

        > [!spoiler]- Questions for whoever runs it
        > - What would we do exactly the same again?
        > - Where did we lose time?
        > - What slowed us down that we can change ourselves?
        > - Whom do we want to thank?`,
    },
  },
  {
    key: 'projekt',
    category: CAT.work,
    name: { de: 'Projekt', en: 'Project' },
    description: {
      de: 'Ein Ordner pro Projekt: Steckbrief mit Zeitplan als Diagramm, Aufgaben mit Terminen, Entscheidungen, Ideen und das Kick-off-Protokoll.',
      en: 'A folder per project: a brief with a timeline diagram, tasks with days, decisions, ideas and the kick-off minutes.',
    },
    folder: { de: 'Neues Projekt', en: 'New project' },
    structure: {
      folders: [
        { path: { de: [], en: [] }, icon: 'folder' },
        { path: { de: ['Protokolle'], en: ['Minutes'] }, icon: 'notes' },
      ],
      notes: [
        {
          key: 'steckbrief',
          path: { de: [], en: [] },
          title: { de: 'Steckbrief', en: 'Brief' },
          tags: { de: ['projekt'], en: ['project'] },
          markdown: {
            de: lines`
              **Ziel:**
              **Warum:**
              **Fertig ist es, wenn:**
              **Start:** {{datum}} · **Ende geplant:** {{datum+56}}

              ## Wer dabei ist

              | Rolle | Wer |
              | --- | --- |
              | Verantwortlich |  |
              | Mitarbeit |  |
              | Entscheidet mit |  |

              ## Zeitplan

              \`\`\`mermaid
              gantt
                  dateFormat YYYY-MM-DD
                  axisFormat %d.%m.
                  section Projekt
                  Kick-off      :milestone, {{iso}}, 0d
                  Planen        :planen, {{iso}}, 14d
                  Umsetzen      :umsetzen, after planen, 35d
                  Abschließen   :after umsetzen, 7d
              \`\`\`

              ## Meilensteine

              | Meilenstein | Bis | Erledigt |
              | --- | --- | --- |
              | Plan steht | {{datum+14}} | nein |
              | Erste Fassung | {{datum+35}} | nein |
              | Abschluss | {{datum+56}} | nein |

              ## Risiken

              | Risiko | Wie wahrscheinlich | Was wir tun |
              | --- | --- | --- |
              |  |  |  |

              Weiter: [[aufgaben|Aufgaben]] · [[entscheidungen|Entscheidungen]] · [[ideen|Ideen und Parkplatz]] · [[kickoff|Kick-off]]`,
            en: lines`
              **Goal:**
              **Why:**
              **Done when:**
              **Start:** {{datum}} · **Planned end:** {{datum+56}}

              ## Who is involved

              | Role | Who |
              | --- | --- |
              | Responsible |  |
              | Contributing |  |
              | Decides with us |  |

              ## Timeline

              \`\`\`mermaid
              gantt
                  dateFormat YYYY-MM-DD
                  axisFormat %d %b
                  section Project
                  Kick-off      :milestone, {{iso}}, 0d
                  Plan          :plan, {{iso}}, 14d
                  Build         :build, after plan, 35d
                  Wrap up       :after build, 7d
              \`\`\`

              ## Milestones

              | Milestone | By | Done |
              | --- | --- | --- |
              | Plan agreed | {{datum+14}} | no |
              | First version | {{datum+35}} | no |
              | Wrap-up | {{datum+56}} | no |

              ## Risks

              | Risk | How likely | What we do |
              | --- | --- | --- |
              |  |  |  |

              Next: [[aufgaben|Tasks]] · [[entscheidungen|Decisions]] · [[ideen|Ideas and parking lot]] · [[kickoff|Kick-off]]`,
          },
        },
        {
          key: 'aufgaben',
          path: { de: [], en: [] },
          title: { de: 'Aufgaben', en: 'Tasks' },
          tags: { de: ['projekt'], en: ['project'] },
          markdown: {
            de: lines`
              Mit Termin stehen sie im Kalender – ein Klick auf den Tag verschiebt ihn.

              ## Jetzt

              - [ ] Kick-off vorbereiten >{{iso+2}}
              - [ ] Plan mit allen abstimmen >{{iso+14}}

              ## Als Nächstes

              - [ ]
              - [ ]

              ## Später

              - [ ]

              ## Erledigt

              - [x] Projekt angelegt

              Zurück zum [[steckbrief|Steckbrief]]`,
            en: lines`
              With a day they show in the calendar – a click on the day moves it.

              ## Now

              - [ ] Prepare the kick-off >{{iso+2}}
              - [ ] Agree the plan with everyone >{{iso+14}}

              ## Next

              - [ ]
              - [ ]

              ## Later

              - [ ]

              ## Done

              - [x] Project set up

              Back to the [[steckbrief|brief]]`,
          },
        },
        {
          key: 'entscheidungen',
          path: { de: [], en: [] },
          title: { de: 'Entscheidungen', en: 'Decisions' },
          tags: { de: ['projekt'], en: ['project'] },
          markdown: {
            de: lines`
              Was entschieden wurde und warum – damit in drei Monaten niemand rätselt.

              | Wann | Entscheidung | Warum | Wer |
              | --- | --- | --- | --- |
              | {{datum-kurz}} | Projekt gestartet |  |  |
              |  |  |  |  |

              Zurück zum [[steckbrief|Steckbrief]]`,
            en: lines`
              What was decided and why – so nobody has to guess three months from now.

              | When | Decision | Why | Who |
              | --- | --- | --- | --- |
              | {{datum-kurz}} | Project started |  |  |
              |  |  |  |  |

              Back to the [[steckbrief|brief]]`,
          },
        },
        {
          key: 'ideen',
          path: { de: [], en: [] },
          title: { de: 'Ideen und Parkplatz', en: 'Ideas and parking lot' },
          tags: { de: ['projekt'], en: ['project'] },
          markdown: {
            de: lines`
              Gute Gedanken, die gerade nicht dran sind. Einmal im Monat durchsehen.

              ## Ideen

              -

              ## Geparkt

              -

              - [ ] Parkplatz durchsehen >{{iso+30}}`,
            en: lines`
              Good thoughts that are not up right now. Look through them once a month.

              ## Ideas

              -

              ## Parked

              -

              - [ ] Go through the parking lot >{{iso+30}}`,
          },
        },
        {
          key: 'kickoff',
          path: { de: ['Protokolle'], en: ['Minutes'] },
          title: { de: 'Kick-off {{datum}}', en: 'Kick-off {{datum}}' },
          tags: { de: ['projekt', 'meeting'], en: ['project', 'meeting'] },
          markdown: {
            de: lines`
              **Dabei:**

              ## Tagesordnung

              1. Ziel und Rahmen – siehe [[steckbrief|Steckbrief]]
              2. Wer macht was
              3. Zeitplan und Meilensteine
              4. Risiken
              5. Wie wir zusammenarbeiten

              ## Notizen



              ## Beschlüsse

              -

              ## Nächste Schritte

              - [ ] Wer: was >{{iso+7}}`,
            en: lines`
              **Present:**

              ## Agenda

              1. Goal and scope – see the [[steckbrief|brief]]
              2. Who does what
              3. Timeline and milestones
              4. Risks
              5. How we work together

              ## Notes



              ## Decisions

              -

              ## Next steps

              - [ ] Who: what >{{iso+7}}`,
          },
        },
      ],
    },
  },
  {
    key: 'sprint',
    category: CAT.work,
    name: { de: 'Sprint', en: 'Sprint' },
    description: {
      de: 'Ein Ordner pro Sprint: Planung mit Kapazität und Backlog, Daily-Notizen, Review und Retro – verknüpft, mit Terminen.',
      en: 'A folder per sprint: planning with capacity and backlog, daily notes, review and retro – linked, with days.',
    },
    folder: { de: 'Sprint KW {{kw}}', en: 'Sprint week {{kw}}' },
    structure: {
      folders: [{ path: { de: [], en: [] }, icon: 'clock' }],
      notes: [
        {
          key: 'planung',
          path: { de: [], en: [] },
          title: { de: 'Sprint-Planung KW {{kw}}', en: 'Sprint planning week {{kw}}' },
          tags: { de: ['sprint'], en: ['sprint'] },
          markdown: {
            de: lines`
              **Sprintziel:**
              **Zeitraum:** {{datum}} bis {{datum+13}}

              ## Wer wie viel Zeit hat

              | Wer | Tage | Anmerkung |
              | --- | --- | --- |
              |  | 10 |  |
              |  | 10 |  |

              ## Backlog

              | Aufgabe | Wer | Schätzung | Stand |
              | --- | --- | --- | --- |
              |  |  |  | offen |
              |  |  |  | offen |
              |  |  |  | offen |

              ## Risiken und Abhängigkeiten

              -

              ## Termine

              - [ ] Sprint-Review >{{iso+13}}
              - [ ] Sprint-Retro >{{iso+13}}

              Weiter: [[daily|Daily-Notizen]] · [[review|Review]] · [[retro|Retro]]`,
            en: lines`
              **Sprint goal:**
              **Period:** {{datum}} to {{datum+13}}

              ## Who has how much time

              | Who | Days | Note |
              | --- | --- | --- |
              |  | 10 |  |
              |  | 10 |  |

              ## Backlog

              | Task | Who | Estimate | Status |
              | --- | --- | --- | --- |
              |  |  |  | open |
              |  |  |  | open |
              |  |  |  | open |

              ## Risks and dependencies

              -

              ## Dates

              - [ ] Sprint review >{{iso+13}}
              - [ ] Sprint retro >{{iso+13}}

              Next: [[daily|Daily notes]] · [[review|Review]] · [[retro|Retro]]`,
          },
        },
        {
          key: 'daily',
          path: { de: [], en: [] },
          title: { de: 'Daily-Notizen', en: 'Daily notes' },
          tags: { de: ['sprint'], en: ['sprint'] },
          markdown: {
            de: lines`
              Jeden Tag ein neuer Abschnitt oben – der neueste zuerst.

              ## {{wochentag}}, {{datum}}

              - **Gestern:**
              - **Heute:**
              - **Hindernisse:**

              Zurück zur [[planung|Sprint-Planung]]`,
            en: lines`
              A new section on top every day – the newest first.

              ## {{wochentag}}, {{datum}}

              - **Yesterday:**
              - **Today:**
              - **Blockers:**

              Back to the [[planung|sprint planning]]`,
          },
        },
        {
          key: 'review',
          path: { de: [], en: [] },
          title: { de: 'Sprint-Review', en: 'Sprint review' },
          tags: { de: ['sprint'], en: ['sprint'] },
          markdown: {
            de: lines`
              **Sprintziel erreicht?** ja / teilweise / nein

              ## Fertig geworden

              | Was | Gezeigt von |
              | --- | --- |
              |  |  |

              ## Nicht geschafft – zurück ins Backlog

              -

              ## Rückmeldungen

              -

              Geplant war: [[planung|Sprint-Planung]]`,
            en: lines`
              **Sprint goal reached?** yes / partly / no

              ## Done

              | What | Shown by |
              | --- | --- |
              |  |  |

              ## Not done – back to the backlog

              -

              ## Feedback

              -

              The plan was: [[planung|sprint planning]]`,
          },
        },
        {
          key: 'retro',
          path: { de: [], en: [] },
          title: { de: 'Sprint-Retro', en: 'Sprint retro' },
          tags: { de: ['sprint', 'retro'], en: ['sprint', 'retro'] },
          markdown: {
            de: lines`
              ## Was lief gut?

              -

              ## Was lief nicht gut?

              -

              ## Was probieren wir im nächsten Sprint?

              | Maßnahme | Wer |
              | --- | --- |
              |  |  |

              Zurück zur [[planung|Sprint-Planung]]`,
            en: lines`
              ## What went well?

              -

              ## What did not go well?

              -

              ## What do we try next sprint?

              | Action | Who |
              | --- | --- |
              |  |  |

              Back to the [[planung|sprint planning]]`,
          },
        },
      ],
    },
  },

  /* ---------------- Learning ---------------- */
  {
    key: 'karteikarten',
    category: CAT.learn,
    name: { de: 'Karteikarten', en: 'Flashcards' },
    description: {
      de: 'Frage oben, Antwort verdeckt – ein Tipp deckt sie auf. Dazu Wiederholungen im Kalender: morgen, in drei Tagen, in einer und in drei Wochen.',
      en: 'Question on top, answer covered – one tap uncovers it. With reviews in the calendar: tomorrow, in three days, in one and in three weeks.',
    },
    folder: { de: 'Lernen', en: 'Learning' },
    title: { de: 'Karteikarten – Thema', en: 'Flashcards – topic' },
    tags: { de: ['lernen', 'karteikarten'], en: ['learning', 'flashcards'] },
    markdown: {
      de: [
        'Erst überlegen, dann mit dem Pfeil aufdecken. Beim nächsten Öffnen ist wieder alles verdeckt.',
        '',
        ...Array.from({ length: 6 }, () => [card.de(), '']).flat(),
        '> [!spoiler]- So machst du neue Karten',
        '> Eine Zeile mit „/“ beginnen und **Zum Aufdecken** wählen – oder eine Karte kopieren und einfügen. Oben steht die Frage, darunter die Antwort.',
        '>',
        '> Mit dem AI-Assistant oder über MCP kannst du dich abfragen lassen: „Frag mich die Karteikarten ab.“',
        '',
        REPEAT.de('Karten wiederholen'),
      ].join('\n'),
      en: [
        'Think first, then uncover with the arrow. The next time the note opens, everything is covered again.',
        '',
        ...Array.from({ length: 6 }, () => [card.en(), '']).flat(),
        '> [!spoiler]- How to make new cards',
        '> Start a line with “/” and choose **Reveal block** – or copy a card and paste it. The question goes on top, the answer below.',
        '>',
        '> With the AI-Assistant or through MCP you can have yourself quizzed: “Quiz me on the flashcards.”',
        '',
        REPEAT.en('Go through the cards'),
      ].join('\n'),
    },
  },
  {
    key: 'vokabeln',
    category: CAT.learn,
    name: { de: 'Vokabeln', en: 'Vocabulary' },
    description: {
      de: 'Eine Lektion zum Abfragen: Wörter und Sätze mit verdeckter Übersetzung, die schwierigen gesammelt, Wiederholungen im Kalender.',
      en: 'A lesson to test yourself on: words and sentences with the translation covered, the hard ones collected, reviews in the calendar.',
    },
    folder: { de: 'Lernen', en: 'Learning' },
    title: { de: 'Vokabeln – Lektion 1', en: 'Vocabulary – lesson 1' },
    tags: { de: ['lernen', 'vokabeln'], en: ['learning', 'vocabulary'] },
    markdown: {
      de: [
        '**Sprache:**  · **Lektion:** 1 · **Aus:** ',
        '',
        '## Wörter',
        '',
        ...Array.from({ length: 6 }, () => [
          card.de('Wort auf Deutsch', '**Übersetzung** – ein Beispielsatz'),
          '',
        ]).flat(),
        '## Sätze',
        '',
        ...Array.from({ length: 2 }, () => [
          card.de('Ein ganzer Satz auf Deutsch', 'Der Satz in der anderen Sprache'),
          '',
        ]).flat(),
        '## Immer wieder schwierig',
        '',
        'Was beim Abfragen danebenging, kommt hier noch einmal hin:',
        '',
        '- ',
        '',
        REPEAT.de('Vokabeln wiederholen'),
      ].join('\n'),
      en: [
        '**Language:**  · **Lesson:** 1 · **From:** ',
        '',
        '## Words',
        '',
        ...Array.from({ length: 6 }, () => [
          card.en('Word in English', '**Translation** – an example sentence'),
          '',
        ]).flat(),
        '## Sentences',
        '',
        ...Array.from({ length: 2 }, () => [
          card.en('A whole sentence in English', 'The sentence in the other language'),
          '',
        ]).flat(),
        '## Still tricky',
        '',
        'What went wrong when testing yourself goes here once more:',
        '',
        '- ',
        '',
        REPEAT.en('Go through the words'),
      ].join('\n'),
    },
  },
  {
    key: 'lernnotiz',
    category: CAT.learn,
    name: { de: 'Lernnotiz', en: 'Study notes' },
    description: {
      de: 'Für Vorlesung, Kurs oder Buchkapitel: Notizen, daraus Fragen mit verdeckter Antwort, eine Zusammenfassung – und Wiederholen nach morgen, einer Woche, einem Monat.',
      en: 'For a lecture, course or chapter: notes, questions with covered answers made from them, a summary – and reviews after a day, a week, a month.',
    },
    folder: { de: 'Lernen', en: 'Learning' },
    title: { de: 'Lernnotiz {{datum}}', en: 'Study notes {{datum}}' },
    tags: { de: ['lernen'], en: ['learning'] },
    markdown: {
      de: [
        '**Fach:**  · **Thema:**  · **Quelle:** ',
        '',
        '## Notizen',
        '',
        'Beim Zuhören oder Lesen: alles, was wichtig ist – in eigenen Worten.',
        '',
        '',
        '',
        '## Fragen zum Abfragen',
        '',
        'Nach dem Lernen: Fragen zu dem, was oben steht. Die Antwort verdeckt – so prüfst du später dich selbst, statt nur nachzulesen.',
        '',
        ...Array.from({ length: 3 }, () => [card.de('Frage', 'Antwort'), '']).flat(),
        '## In drei Sätzen',
        '',
        '',
        '',
        '## Noch nicht verstanden',
        '',
        '- ',
        '',
        '## Wiederholen',
        '',
        '- [ ] Fragen durchgehen – morgen >{{iso+1}}',
        '- [ ] Fragen durchgehen – in einer Woche >{{iso+7}}',
        '- [ ] Fragen durchgehen – in einem Monat >{{iso+30}}',
      ].join('\n'),
      en: [
        '**Subject:**  · **Topic:**  · **Source:** ',
        '',
        '## Notes',
        '',
        'While listening or reading: everything that matters – in your own words.',
        '',
        '',
        '',
        '## Questions to test yourself',
        '',
        'After studying: questions about what is above, with the answer covered – so later you test yourself instead of just rereading.',
        '',
        ...Array.from({ length: 3 }, () => [card.en('Question', 'Answer'), '']).flat(),
        '## In three sentences',
        '',
        '',
        '',
        '## Not understood yet',
        '',
        '- ',
        '',
        '## Review',
        '',
        '- [ ] Go through the questions – tomorrow >{{iso+1}}',
        '- [ ] Go through the questions – in a week >{{iso+7}}',
        '- [ ] Go through the questions – in a month >{{iso+30}}',
      ].join('\n'),
    },
  },
  {
    key: 'pruefung',
    category: CAT.learn,
    name: { de: 'Prüfungsvorbereitung', en: 'Exam preparation' },
    description: {
      de: 'Ein Ordner bis zur Prüfung: Lernplan über drei Wochen mit Terminen, Karteikarten je Thema, Begriffe auf einen Blick und eine Fehlerliste.',
      en: 'A folder until the exam: a three-week study plan with days, flashcards per topic, terms at a glance and a list of mistakes.',
    },
    folder: { de: 'Prüfung {{monat}}', en: 'Exam {{monat}}' },
    structure: {
      folders: [{ path: { de: [], en: [] }, icon: 'notes' }],
      notes: [
        {
          key: 'plan',
          path: { de: [], en: [] },
          title: { de: 'Lernplan', en: 'Study plan' },
          tags: { de: ['lernen', 'prüfung'], en: ['learning', 'exam'] },
          markdown: {
            de: lines`
              **Prüfung:** {{wochentag+21}}, {{datum+21}} · **Wo:**  · **Erlaubte Hilfsmittel:**

              Die Termine unten stehen im Kalender. Liegt die Prüfung an einem anderen Tag, verschiebst du sie mit einem Klick auf den Tag – oder du legst die Vorlage im Kalender drei Wochen vorher an.

              ## Der Stoff

              | Thema | Kapitel | Gelernt bis | Sitzt? |
              | --- | --- | --- | --- |
              | Thema 1 |  | {{datum-kurz+5}} | noch nicht |
              | Thema 2 |  | {{datum-kurz+10}} | noch nicht |
              | Thema 3 |  | {{datum-kurz+14}} | noch nicht |

              ## Der Plan

              - [ ] Stoff sammeln und auf die Themen aufteilen >{{iso}}
              - [ ] Thema 1 lernen und Karteikarten schreiben >{{iso+3}}
              - [ ] Thema 1 wiederholen >{{iso+5}}
              - [ ] Thema 2 lernen und Karteikarten schreiben >{{iso+7}}
              - [ ] Thema 2 wiederholen >{{iso+10}}
              - [ ] Thema 3 lernen >{{iso+12}}
              - [ ] Alles einmal durchgehen >{{iso+15}}
              - [ ] Probeprüfung unter Zeitdruck >{{iso+17}}
              - [ ] Die Fehlerliste nacharbeiten >{{iso+19}}
              - [ ] Ausschlafen, Sachen packen >{{iso+20}}
              - [ ] Prüfung >{{iso+21}}

              Dazu: [[karten1|Karteikarten Thema 1]] · [[karten2|Karteikarten Thema 2]] · [[begriffe|Begriffe und Formeln]] · [[fehler|Fehlerliste]]`,
            en: lines`
              **Exam:** {{wochentag+21}}, {{datum+21}} · **Where:**  · **Allowed aids:**

              The days below are in the calendar. If the exam is on another day, move them with a click on the day – or create the template in the calendar three weeks before.

              ## The material

              | Topic | Chapters | Learned by | Solid? |
              | --- | --- | --- | --- |
              | Topic 1 |  | {{datum-kurz+5}} | not yet |
              | Topic 2 |  | {{datum-kurz+10}} | not yet |
              | Topic 3 |  | {{datum-kurz+14}} | not yet |

              ## The plan

              - [ ] Gather the material and split it into topics >{{iso}}
              - [ ] Learn topic 1 and write flashcards >{{iso+3}}
              - [ ] Go over topic 1 again >{{iso+5}}
              - [ ] Learn topic 2 and write flashcards >{{iso+7}}
              - [ ] Go over topic 2 again >{{iso+10}}
              - [ ] Learn topic 3 >{{iso+12}}
              - [ ] Go through everything once >{{iso+15}}
              - [ ] Mock exam against the clock >{{iso+17}}
              - [ ] Work through the list of mistakes >{{iso+19}}
              - [ ] Sleep in, pack your things >{{iso+20}}
              - [ ] Exam >{{iso+21}}

              Also: [[karten1|Flashcards topic 1]] · [[karten2|Flashcards topic 2]] · [[begriffe|Terms and formulas]] · [[fehler|List of mistakes]]`,
          },
        },
        ...[1, 2].map((n) => ({
          key: `karten${n}`,
          path: { de: [], en: [] },
          title: { de: `Karteikarten Thema ${n}`, en: `Flashcards topic ${n}` },
          tags: { de: ['lernen', 'karteikarten'], en: ['learning', 'flashcards'] },
          markdown: {
            de: [...Array.from({ length: 5 }, () => [card.de(), '']).flat(), 'Zurück zum [[plan|Lernplan]]'].join('\n'),
            en: [...Array.from({ length: 5 }, () => [card.en(), '']).flat(), 'Back to the [[plan|study plan]]'].join(
              '\n',
            ),
          },
        })),
        {
          key: 'begriffe',
          path: { de: [], en: [] },
          title: { de: 'Begriffe und Formeln', en: 'Terms and formulas' },
          tags: { de: ['lernen'], en: ['learning'] },
          markdown: {
            de: lines`
              Alles, was man auswendig wissen muss, auf einen Blick.

              | Begriff oder Formel | Bedeutung | Beispiel |
              | --- | --- | --- |
              |  |  |  |
              |  |  |  |
              |  |  |  |

              Zurück zum [[plan|Lernplan]]`,
            en: lines`
              Everything you need to know by heart, at a glance.

              | Term or formula | Meaning | Example |
              | --- | --- | --- |
              |  |  |  |
              |  |  |  |
              |  |  |  |

              Back to the [[plan|study plan]]`,
          },
        },
        {
          key: 'fehler',
          path: { de: [], en: [] },
          title: { de: 'Fehlerliste', en: 'List of mistakes' },
          tags: { de: ['lernen'], en: ['learning'] },
          markdown: {
            de: [
              'Was in Übungen oder der Probeprüfung danebenging – als Karte: oben die Aufgabe, verdeckt die richtige Lösung und warum.',
              '',
              card.de('Aufgabe, bei der ich falsch lag', '**Richtig:** … – **Mein Fehler war:** …'),
              '',
              card.de('Aufgabe, bei der ich falsch lag', '**Richtig:** … – **Mein Fehler war:** …'),
              '',
              'Zurück zum [[plan|Lernplan]]',
            ].join('\n'),
            en: [
              'What went wrong in exercises or the mock exam – as a card: the task on top, covered the right answer and why.',
              '',
              card.en('A task I got wrong', '**Right:** … – **My mistake was:** …'),
              '',
              card.en('A task I got wrong', '**Right:** … – **My mistake was:** …'),
              '',
              'Back to the [[plan|study plan]]',
            ].join('\n'),
          },
        },
      ],
    },
  },
  {
    key: 'buch',
    category: CAT.learn,
    name: { de: 'Buchnotiz', en: 'Book notes' },
    description: {
      de: 'Was in einem Buch steckt: die Gedanken, die Zitate, was du mitnimmst – und Fragen, um es später noch zu wissen.',
      en: 'What a book holds: the ideas, the quotes, what you take away – and questions to still know it later.',
    },
    folder: { de: 'Bücher', en: 'Books' },
    title: { de: 'Titel des Buchs', en: 'Title of the book' },
    tags: { de: ['buch'], en: ['book'] },
    markdown: {
      de: lines`
        **Von:**  · **Gelesen:** {{monat}} {{jahr}} · **Wie gut:** /5

        ## Worum es geht – in drei Sätzen



        ## Die wichtigsten Gedanken

        1.
        2.
        3.

        ## Zitate

        >

        ## Was ich mitnehme

        - [ ] Eine Sache ausprobieren:

        ## Fragen, um es zu behalten

        > [!spoiler]- Was ist die Kernaussage des Buchs?
        >

        > [!spoiler]- Welches Beispiel ist mir geblieben?
        >

        ## Weiterlesen

        - `,
      en: lines`
        **By:**  · **Read:** {{monat}} {{jahr}} · **How good:** /5

        ## What it is about – in three sentences



        ## The key ideas

        1.
        2.
        3.

        ## Quotes

        >

        ## What I take away

        - [ ] Try one thing:

        ## Questions to remember it by

        > [!spoiler]- What is the book's main point?
        >

        > [!spoiler]- Which example stuck with me?
        >

        ## Read next

        - `,
    },
  },

  /* ---------------- Personal ---------------- */
  {
    key: 'rezept',
    category: CAT.life,
    name: { de: 'Rezept', en: 'Recipe' },
    description: {
      de: 'Zutaten zum Abhaken beim Einkaufen und Kochen, die Schritte, Tipps – und was du beim nächsten Mal anders machst.',
      en: 'Ingredients to tick off while shopping and cooking, the steps, tips – and what you will do differently next time.',
    },
    folder: { de: 'Rezepte', en: 'Recipes' },
    title: { de: 'Name des Gerichts', en: 'Name of the dish' },
    tags: { de: ['rezept'], en: ['recipe'] },
    markdown: {
      de: lines`
        **Für:** 4 Portionen · **Zeit:** 30 Minuten · **Schwierigkeit:** leicht

        ## Zutaten

        - [ ]
        - [ ]
        - [ ]
        - [ ]

        ## So geht es

        1.
        2.
        3.

        ## Tipps

        -

        ## Beim nächsten Mal

        -

        **Quelle:** `,
      en: lines`
        **Serves:** 4 · **Time:** 30 minutes · **Difficulty:** easy

        ## Ingredients

        - [ ]
        - [ ]
        - [ ]
        - [ ]

        ## Method

        1.
        2.
        3.

        ## Tips

        -

        ## Next time

        -

        **Source:** `,
    },
  },
  {
    key: 'reise',
    category: CAT.life,
    name: { de: 'Reiseplanung', en: 'Trip planning' },
    description: {
      de: 'Ein Ordner pro Reise: Überblick mit Unterkunft und Budget, eine Packliste zum Abhaken und ein Plan für jeden Tag.',
      en: 'A folder per trip: an overview with stays and budget, a packing list to tick off and a plan for every day.',
    },
    folder: { de: 'Reise {{monat}} {{jahr}}', en: 'Trip {{monat}} {{jahr}}' },
    structure: {
      folders: [{ path: { de: [], en: [] }, icon: 'sparkles' }],
      notes: [
        {
          key: 'ueberblick',
          path: { de: [], en: [] },
          title: { de: 'Überblick', en: 'Overview' },
          tags: { de: ['reise'], en: ['travel'] },
          markdown: {
            de: lines`
              **Wohin:**
              **Wann:** {{datum}} bis {{datum+7}}
              **Wer:**

              ## Unterkunft

              | Wo | Von | Bis | Bestätigung |
              | --- | --- | --- | --- |
              |  | {{datum-kurz}} | {{datum-kurz+7}} |  |

              ## Hin und zurück

              | Was | Wann | Nummer |
              | --- | --- | --- |
              | Hinfahrt |  |  |
              | Rückfahrt |  |  |

              ## Budget

              | Posten | Geplant | Ausgegeben |
              | --- | --- | --- |
              | Anreise |  |  |
              | Unterkunft |  |  |
              | Essen |  |  |
              | Ausflüge |  |  |
              | **Summe** |  |  |

              ## Vorher erledigen

              - [ ] Ausweis oder Reisepass – noch gültig? >{{iso}}
              - [ ] Unterkunft buchen >{{iso+1}}
              - [ ] Reiseversicherung prüfen >{{iso+3}}

              ## Wichtige Nummern

              -

              Dazu: [[packliste|Packliste]] · [[tage|Tag für Tag]]`,
            en: lines`
              **Where:**
              **When:** {{datum}} to {{datum+7}}
              **Who:**

              ## Where we stay

              | Where | From | To | Confirmation |
              | --- | --- | --- | --- |
              |  | {{datum-kurz}} | {{datum-kurz+7}} |  |

              ## There and back

              | What | When | Number |
              | --- | --- | --- |
              | Outward |  |  |
              | Return |  |  |

              ## Budget

              | Item | Planned | Spent |
              | --- | --- | --- |
              | Travel |  |  |
              | Stay |  |  |
              | Food |  |  |
              | Trips |  |  |
              | **Total** |  |  |

              ## Before we go

              - [ ] ID card or passport – still valid? >{{iso}}
              - [ ] Book where we stay >{{iso+1}}
              - [ ] Check the travel insurance >{{iso+3}}

              ## Important numbers

              -

              Also: [[packliste|Packing list]] · [[tage|Day by day]]`,
          },
        },
        {
          key: 'packliste',
          path: { de: [], en: [] },
          title: { de: 'Packliste', en: 'Packing list' },
          tags: { de: ['reise'], en: ['travel'] },
          markdown: {
            de: lines`
              ## Papiere

              - [ ] Ausweis oder Reisepass
              - [ ] Tickets und Buchungen
              - [ ] Bankkarte und etwas Bargeld
              - [ ] Krankenversicherungskarte

              ## Kleidung

              - [ ]
              - [ ] Bequeme Schuhe
              - [ ] Regenjacke

              ## Technik

              - [ ] Handy und Ladegerät
              - [ ] Reiseadapter
              - [ ] Kopfhörer

              ## Bad

              - [ ] Zahnbürste und Zahnpasta
              - [ ] Sonnencreme
              - [ ] Medikamente

              ## Sonstiges

              - [ ]

              Zurück zum [[ueberblick|Überblick]]`,
            en: lines`
              ## Papers

              - [ ] ID card or passport
              - [ ] Tickets and bookings
              - [ ] Bank card and some cash
              - [ ] Health insurance card

              ## Clothes

              - [ ]
              - [ ] Comfortable shoes
              - [ ] Rain jacket

              ## Tech

              - [ ] Phone and charger
              - [ ] Travel adapter
              - [ ] Headphones

              ## Bathroom

              - [ ] Toothbrush and toothpaste
              - [ ] Sunscreen
              - [ ] Medicine

              ## Other

              - [ ]

              Back to the [[ueberblick|overview]]`,
          },
        },
        {
          key: 'tage',
          path: { de: [], en: [] },
          title: { de: 'Tag für Tag', en: 'Day by day' },
          tags: { de: ['reise'], en: ['travel'] },
          markdown: {
            de: lines`
              | Tag | Plan | Essen | Notiz |
              | --- | --- | --- | --- |
              | {{wochentag}}, {{datum-kurz}} | Ankommen |  |  |
              | {{wochentag+1}}, {{datum-kurz+1}} |  |  |  |
              | {{wochentag+2}}, {{datum-kurz+2}} |  |  |  |
              | {{wochentag+3}}, {{datum-kurz+3}} |  |  |  |
              | {{wochentag+4}}, {{datum-kurz+4}} |  |  |  |
              | {{wochentag+5}}, {{datum-kurz+5}} |  |  |  |
              | {{wochentag+6}}, {{datum-kurz+6}} |  |  |  |
              | {{wochentag+7}}, {{datum-kurz+7}} | Heimfahrt |  |  |

              ## Ideen, wenn Zeit bleibt

              -

              ## Schön war

              -

              Zurück zum [[ueberblick|Überblick]]`,
            en: lines`
              | Day | Plan | Food | Note |
              | --- | --- | --- | --- |
              | {{wochentag}}, {{datum-kurz}} | Arrive |  |  |
              | {{wochentag+1}}, {{datum-kurz+1}} |  |  |  |
              | {{wochentag+2}}, {{datum-kurz+2}} |  |  |  |
              | {{wochentag+3}}, {{datum-kurz+3}} |  |  |  |
              | {{wochentag+4}}, {{datum-kurz+4}} |  |  |  |
              | {{wochentag+5}}, {{datum-kurz+5}} |  |  |  |
              | {{wochentag+6}}, {{datum-kurz+6}} |  |  |  |
              | {{wochentag+7}}, {{datum-kurz+7}} | Go home |  |  |

              ## Ideas if there is time

              -

              ## Lovely moments

              -

              Back to the [[ueberblick|overview]]`,
          },
        },
      ],
    },
  },
  {
    key: 'einkauf',
    category: CAT.life,
    name: { de: 'Einkaufsliste', en: 'Shopping list' },
    description: {
      de: 'Nach Abteilungen sortiert, wie man durch den Laden geht – abhaken, fertig.',
      en: 'Sorted by aisle, the way you walk through the shop – tick off, done.',
    },
    title: { de: 'Einkauf {{datum-kurz}}', en: 'Shopping {{datum-kurz}}' },
    tags: { de: ['einkauf'], en: ['shopping'] },
    markdown: {
      de: ['Obst und Gemüse', 'Brot und Backwaren', 'Kühlregal', 'Vorrat', 'Getränke', 'Drogerie und Haushalt']
        .map((aisle) => `## ${aisle}\n\n- [ ] `)
        .join('\n\n'),
      en: ['Fruit and vegetables', 'Bread and bakery', 'Chilled', 'Cupboard', 'Drinks', 'Household']
        .map((aisle) => `## ${aisle}\n\n- [ ] `)
        .join('\n\n'),
    },
  },
  {
    key: 'umzug',
    category: CAT.life,
    name: { de: 'Umzug', en: 'Moving house' },
    description: {
      de: 'Im Kalender am Umzugstag anlegen: Die Aufgaben verteilen sich von selbst auf die acht Wochen davor und die Zeit danach.',
      en: 'Create it in the calendar on moving day: the tasks spread by themselves over the eight weeks before and the time after.',
    },
    title: { de: 'Umzug am {{datum}}', en: 'Moving on {{datum}}' },
    tags: { de: ['umzug'], en: ['moving'] },
    markdown: {
      de: lines`
        **Neue Adresse:**
        **Umzugstag:** {{wochentag}}, {{datum}}

        ## Acht Wochen vorher

        - [ ] Alte Wohnung kündigen – Kündigungsfrist prüfen >{{iso-56}}
        - [ ] Umzugsfirma oder Helfer und Transporter anfragen >{{iso-56}}
        - [ ] Ausmisten: verkaufen, verschenken, wegwerfen >{{iso-49}}

        ## Vier Wochen vorher

        - [ ] Urlaub für den Umzugstag nehmen >{{iso-28}}
        - [ ] Halteverbot vor beiden Häusern beantragen >{{iso-28}}
        - [ ] Kartons, Klebeband und Polster besorgen >{{iso-28}}
        - [ ] Nachsendeauftrag stellen >{{iso-21}}
        - [ ] Strom, Internet und Versicherungen ummelden >{{iso-21}}

        ## In der letzten Woche

        - [ ] Alles bis auf das Nötigste packen >{{iso-7}}
        - [ ] Kühlschrank abtauen >{{iso-2}}
        - [ ] Werkzeug, Snacks und Getränke für die Helfer >{{iso-1}}

        ## Am Umzugstag

        - [ ] Zählerstände in beiden Wohnungen notieren >{{iso}}
        - [ ] Übergabe der alten Wohnung mit Protokoll >{{iso}}

        ## Danach

        - [ ] Wohnsitz ummelden >{{iso+7}}
        - [ ] Neue Adresse bei Bank, Arbeit und Krankenkasse >{{iso+7}}
        - [ ] Kaution der alten Wohnung zurückfordern >{{iso+30}}

        ## Zählerstände

        | Zähler | Alte Wohnung | Neue Wohnung |
        | --- | --- | --- |
        | Strom |  |  |
        | Gas oder Wärme |  |  |
        | Wasser |  |  |

        ## Kontakte

        | Wer | Telefon |
        | --- | --- |
        | Vermieter alt |  |
        | Vermieter neu |  |
        | Umzugsfirma |  |`,
      en: lines`
        **New address:**
        **Moving day:** {{wochentag}}, {{datum}}

        ## Eight weeks before

        - [ ] Give notice on the old place – check the notice period >{{iso-56}}
        - [ ] Ask removal firms, or friends and a van >{{iso-56}}
        - [ ] Declutter: sell, give away, throw out >{{iso-49}}

        ## Four weeks before

        - [ ] Take the moving day off >{{iso-28}}
        - [ ] Arrange parking for the van at both homes >{{iso-28}}
        - [ ] Get boxes, tape and padding >{{iso-28}}
        - [ ] Set up mail forwarding >{{iso-21}}
        - [ ] Move power, internet and insurance >{{iso-21}}

        ## In the last week

        - [ ] Pack everything but the essentials >{{iso-7}}
        - [ ] Defrost the fridge >{{iso-2}}
        - [ ] Tools, snacks and drinks for the helpers >{{iso-1}}

        ## On moving day

        - [ ] Note the meter readings in both homes >{{iso}}
        - [ ] Hand over the old place with a checklist >{{iso}}

        ## After

        - [ ] Register the new address where required >{{iso+7}}
        - [ ] New address at the bank, work and doctor >{{iso+7}}
        - [ ] Ask for the old deposit back >{{iso+30}}

        ## Meter readings

        | Meter | Old home | New home |
        | --- | --- | --- |
        | Electricity |  |  |
        | Gas or heating |  |  |
        | Water |  |  |

        ## Contacts

        | Who | Phone |
        | --- | --- |
        | Old landlord |  |
        | New landlord |  |
        | Removal firm |  |`,
    },
  },
  {
    key: 'geschenke',
    category: CAT.life,
    name: { de: 'Geschenkideen', en: 'Gift ideas' },
    description: {
      de: 'Ideen sammeln, wenn sie kommen – für Geburtstage und Feste, mit Budget, und was schon verschenkt ist.',
      en: 'Collect ideas when they come – for birthdays and holidays, with a budget, and what has been given already.',
    },
    title: { de: 'Geschenkideen', en: 'Gift ideas' },
    tags: { de: ['geschenke'], en: ['gifts'] },
    markdown: {
      de: lines`
        Fällt dir unterm Jahr etwas ein, kommt es gleich hierher.

        ## Anlässe

        | Für wen | Anlass | Wann | Idee | Budget | Besorgt |
        | --- | --- | --- | --- | --- | --- |
        |  | Geburtstag |  |  |  | nein |
        |  |  |  |  |  | nein |

        ## Ideen, die mir begegnet sind

        -

        ## Rechtzeitig besorgen

        - [ ] Geschenk für … besorgen >{{iso+14}}

        ## Schon verschenkt

        | Für wen | Was | Wann |
        | --- | --- | --- |
        |  |  |  |`,
      en: lines`
        When something comes to mind during the year, it goes here right away.

        ## Occasions

        | For whom | Occasion | When | Idea | Budget | Got it |
        | --- | --- | --- | --- | --- | --- |
        |  | Birthday |  |  |  | no |
        |  |  |  |  |  | no |

        ## Ideas I came across

        -

        ## Get it in time

        - [ ] Get a gift for … >{{iso+14}}

        ## Given already

        | For whom | What | When |
        | --- | --- | --- |
        |  |  |  |`,
    },
  },
  {
    key: 'haushalt',
    category: CAT.life,
    name: { de: 'Haushaltsbuch', en: 'Monthly budget' },
    description: {
      de: 'Ein Monat in Zahlen: Einnahmen, feste und veränderliche Ausgaben, die Bilanz – und ein Termin, um Abos zu prüfen.',
      en: 'A month in numbers: income, fixed and changing costs, the balance – and a day to check the subscriptions.',
    },
    folder: { de: 'Finanzen/{{jahr}}', en: 'Money/{{jahr}}' },
    title: { de: 'Haushalt {{monat}} {{jahr}}', en: 'Budget {{monat}} {{jahr}}' },
    tags: { de: ['finanzen'], en: ['money'] },
    markdown: {
      de: lines`
        ## Einnahmen

        | Was | Betrag |
        | --- | --- |
        | Gehalt |  |
        | Sonstiges |  |
        | **Summe** |  |

        ## Feste Ausgaben

        | Was | Betrag | Fällig am |
        | --- | --- | --- |
        | Miete |  |  |
        | Strom und Heizung |  |  |
        | Versicherungen |  |  |
        | Handy und Internet |  |  |
        | Abos |  |  |
        | **Summe** |  |  |

        ## Was sonst anfiel

        | Tag | Was | Wofür | Betrag |
        | --- | --- | --- | --- |
        | {{datum-kurz}} |  | Lebensmittel |  |
        |  |  |  |  |

        ## Bilanz

        **Einnahmen minus Ausgaben:**
        **Davon gespart:**

        - [ ] Abos durchsehen – brauche ich alle noch? >{{iso+30}}`,
      en: lines`
        ## Income

        | What | Amount |
        | --- | --- |
        | Salary |  |
        | Other |  |
        | **Total** |  |

        ## Fixed costs

        | What | Amount | Due on |
        | --- | --- | --- |
        | Rent |  |  |
        | Power and heating |  |  |
        | Insurance |  |  |
        | Phone and internet |  |  |
        | Subscriptions |  |  |
        | **Total** |  |  |

        ## Everything else

        | Day | What | For | Amount |
        | --- | --- | --- | --- |
        | {{datum-kurz}} |  | Groceries |  |
        |  |  |  |  |

        ## Balance

        **Income minus costs:**
        **Saved from it:**

        - [ ] Go through the subscriptions – do I need them all? >{{iso+30}}`,
    },
  },
]

const HEAD = {
  de: { name: 'Grundausstattung', description: 'Die Vorlagen, die mit Snowfox Notes kommen.' },
  en: { name: 'Starter set', description: 'The templates that come with Snowfox Notes.' },
}

/**
 * Empty items keep the space after their marker – `- [ ]` without one is no task but text.
 * Labels end their bold before the colon: typing after `**Ziel:**` would carry on in bold.
 * Label lines one below the other would be one paragraph – one line in the editor – so a blank line parts them.
 */
const finish = (markdown) =>
  markdown
    .replace(/^(\s*(?:[-*+]|\d+\.)(?: \[[ xX]\])?)$/gm, '$1 ')
    .replace(/\*\*([^*\n]+?):\*\*/g, '**$1**:')
    // A row of labels with one to fill in reads "Wo: · Mit:" – each gets a line then.
    .replace(/^\*\*.*$/gm, (line) => (/\*\*:\s*(?:·|$)/.test(line) ? line.split(/\s+·\s+(?=\*\*)/).join('\n\n') : line))
    .replace(/^(\*\*[^*\n]+\*\*:.*)\n(?=\*\*[^*\n]+\*\*:)/gm, '$1\n\n')

for (const lang of ['de', 'en']) {
  const pickRaw = (value) =>
    value && typeof value === 'object' && !Array.isArray(value) && lang in value ? value[lang] : value
  const pick = (value) => {
    const picked = pickRaw(value)
    return typeof picked === 'string' && picked.includes('\n') ? finish(picked) : picked
  }
  const templates = TEMPLATES.map((t) => {
    const row = { key: t.key, name: pick(t.name), description: pick(t.description), category: pick(t.category) }
    if (t.folder) row.folder = pick(t.folder)
    if (t.structure) {
      row.structure = {
        folders: t.structure.folders.map((f) => ({ path: pick(f.path), icon: f.icon })),
        notes: t.structure.notes.map((n) => ({
          key: n.key,
          path: pick(n.path),
          title: pick(n.title),
          tags: pick(n.tags),
          markdown: pick(n.markdown),
        })),
      }
    } else {
      Object.assign(row, { title: pick(t.title), tags: pick(t.tags), markdown: pick(t.markdown) })
    }
    return row
  })
  const manifest = {
    format: 'snowfox-vorlagen',
    version: 1,
    id: 'snowfox.grundausstattung',
    ...HEAD[lang],
    author: 'Snowfox Notes',
    templates,
  }
  fs.writeFileSync(`resources/templates/${lang}.json`, JSON.stringify(manifest, null, 4) + '\n')
  console.log(lang, templates.length, 'templates')
}
