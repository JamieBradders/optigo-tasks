# OptiGo Tasks

OptiGo Tasks is a lightweight, self-hosted project manager for an individual or a small team: Projects hold Tasks that move across a board.

## Language

### Projects and people

**Project**:
The top-level container in Optigo, holding its own **Members**, **Categories** and **Tasks**. There is no workspace or team above it.
_Avoid_: Workspace, team, board (the board is a view of a Project)

**Key**:
A short uppercase code that identifies a **Project** (e.g. `OPT`) and prefixes its **Task Identifiers**.
_Avoid_: Prefix, slug, code

**Member**:
A user who belongs to a **Project** and can work on its **Tasks**, **Categories** and **Comments**.
_Avoid_: Collaborator, participant, user (when meaning someone in a Project)

**Owner**:
The single **Member** who is responsible for a **Project**, and the only one who can manage its **Members**, transfer ownership, or delete it.
_Avoid_: Admin, creator, manager

**Invitation**:
A pending offer, addressed to one email, to become a **Member** of a **Project**. It can be revoked, and it expires if not accepted.
_Avoid_: Invite request, join request

### Work

**Task**:
A unit of work within a **Project**, with a title, description, **Status**, **Assignees** and **Categories**.
_Avoid_: Issue, ticket, card (a card is how a Task looks on the board)

**Task Identifier**:
A **Task**'s human-readable reference, made of its **Project**'s **Key** and a sequential number that is never reused (e.g. `OPT-42`). The number is permanent; the prefix follows the **Key**, so changing the Key changes every Task Identifier in the Project.
_Avoid_: Ticket number, ID

**Status**:
Where a **Task** stands in its lifecycle: one of _Backlog_, _Todo_, _In Progress_ or _Done_. Each Status is a column on the board.
_Avoid_: State, column, stage, lane

**Done window**:
The last 14 days. By default the board's Done column shows only the **Tasks** completed within it, and a Member can turn on "Show all" to see older ones too.
_Avoid_: Archive, retention period

**Creator**:
The **Member** who created a **Task**. It stays on record even if they later stop being a Member.
_Avoid_: Reporter, author (reserved for **Comments**)

**Assignee**:
A **Member** responsible for a **Task**. A Task may have none or several.
_Avoid_: Owner (reserved for **Projects**), responsible

**Category**:
A named, coloured marker defined within a **Project**, which **Members** attach to any number of its **Tasks** to group them.
_Avoid_: Label, tag

**Draft**:
A **Member**'s unsaved changes to a **Task**'s description, kept only while they have that Task open and never seen by other Members.
_Avoid_: Autosave, unsaved version, revision

**Comment**:
A message written by a **Member** (its author) on a **Task**.
_Avoid_: Note, reply, activity

**Mention**:
A reference to a **Member** inside a **Task**'s description or a **Comment**.
_Avoid_: Tag, ping
