# Projects are the top-level container

Optigo has no workspace or team layer: a **Project** is the top-level container, and membership (with a single **Owner**) is held per Project. Optigo is self-hosted for an individual or a small team, so the installation itself already plays the role a workspace plays in tools like Linear. A layer above Projects would add a second membership model, and a second set of invitations and permissions, for no benefit at this scale.

## Consequences

- Any user can create a Project. There is no install-wide admin in phase 1.
- Things that might belong to a workspace in other tools, such as **Categories** and **Statuses**, are scoped to a Project or fixed globally.
- Adding a workspace later would mean migrating every Project and its membership into one, so it should be a deliberate decision, not something that drifts in.
