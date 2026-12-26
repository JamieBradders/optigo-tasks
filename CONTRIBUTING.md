# Contributing to OptiGo Tasks

Thanks for wanting to help. Bug reports, ideas and pull requests are all welcome.

- [Report a bug](#report-a-bug)
- [Report a security problem](#report-a-security-problem)
- [Suggest a feature](#suggest-a-feature)
- [Set up the project](#set-up-the-project)
- [Make a change](#make-a-change)
- [Open a pull request](#open-a-pull-request)

## Report a bug

Check the [existing issues](https://github.com/JamieBradders/optigo-tasks/issues) first. If yours isn't there, open a new one and include:

- What you did, what you expected and what happened instead
- The version you're running, and whether you installed it on Umbrel or with Docker Compose
- Your browser and device, if the problem is on screen
- Any errors from the log (`docker compose logs web` with Docker Compose)

Remove passwords, keys and email addresses from anything you paste.

## Report a security problem

Please don't open a public issue. [Report it privately](https://github.com/JamieBradders/optigo-tasks/security/advisories/new) instead, so it can be fixed before it is widely known.

## Suggest a feature

Open an issue that describes the problem you want to solve, as well as your idea for solving it.

OptiGo Tasks is for one person or a small team, and it aims to do one job well: manage tasks. Some good ideas won't fit that, so please open an issue before you build anything large.

## Set up the project

The app is built with Laravel, Inertia, React and Tailwind CSS. You need:

- PHP 8.4.1 or later, and Composer
- Node.js 22.18 or later in the 22 series, or 24.11 or later in the 24 series

Fork the repository, clone your fork, then run this in its folder:

```sh
composer setup
composer dev
```

`composer setup` installs everything, creates your `.env` file and sets up a SQLite database. `composer dev` starts the app, by default at <http://localhost:8000>.

Create an account when you first open the app. Only the first person can sign up freely. To let more people register while you're developing, set `OPTIGO_OPEN_REGISTRATION=true` in `.env`.

Emails are written to `storage/logs/laravel.log` instead of being sent.

## Make a change

Before you start, two things are worth a look:

- [GLOSSARY.md](GLOSSARY.md) defines the words the app uses, such as Project, Member and Category. Use the same words in code, tests and on screen.
- [docs/adr](docs/adr) records the bigger design decisions and the reasons for them.

Add or update tests for any change in behaviour:

| Tests                      | Where                            |
| -------------------------- | -------------------------------- |
| Server behaviour           | `tests/Feature`                  |
| Behaviour in the browser   | `tests/Browser`                  |
| TypeScript                 | Beside the code, as `*.test.ts`  |
| The Docker image, upgrades | `tests/Docker` (requires Docker) |

The browser tests need Chromium. Install it once:

```sh
npx playwright install chromium
```

Fix formatting before you commit:

```sh
composer lint
npm run check:fix
```

Then run all the checks:

```sh
composer ci:check
npm test -- --run
```

`composer ci:check` covers formatting, types and the PHP tests, including the browser tests. `npm test` runs the TypeScript tests.

## Open a pull request

- Keep each pull request to one change.
- Explain what changed and why, and link to the issue if there is one.
- Add screenshots for anything that changes how the app looks, on desktop and phone.
- Start the title with `feat:`, `fix:`, `docs:` or `chore:`, such as `fix: keep the board's place after closing a task`.
- Update the [README](README.md) if you change how the app is installed or set up.

GitHub runs the checks and the Docker tests on every pull request, and they need to pass before it can be merged.

You're welcome to use AI tools, but you're responsible for what you submit. Read it, test it and make sure you can explain it.

## Licence

OptiGo Tasks is released under the [GNU Affero General Public License v3.0](LICENSE). By contributing, you agree that your contribution is released under the same licence.
