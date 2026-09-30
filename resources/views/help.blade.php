@extends('layouts.app')

@section('title', 'Help')

@section('content')
    <h1>Help</h1>

    <h2>Connecting Claude Code to get-id</h2>
    <ol>
        <li>
            Create a token on the <a href="{{ route('tokens.index') }}">tokens page</a> —
            its value is shown once, right after creation, and is stored nowhere else.
        </li>
        <li>
            Run the command with your token in place of <code>&lt;token&gt;</code>:
            @include('partials.mcp-connect-command', ['token' => '<token>'])
        </li>
        <li>
            A running Claude Code session has no slash command that adds a server —
            <code>/mcp</code> only lists and authorizes. Run the same command with the
            <code>!</code> prefix.
        </li>
        <li>
            A running session does not pick up a new server on its own: run
            <code>/reload-plugins</code> or restart the session.
        </li>
        <li>
            Check the connection: <code>claude mcp list</code> must show <code>get-id</code>.
        </li>
    </ol>

    <h2>What to put in the project's CLAUDE.md</h2>
    <p>
        Without this instruction the assistant takes a number out of habit — by listing the directory — and
        the service cannot protect it from a race. Add the block to the repository's root
        <code>CLAUDE.md</code>. It is a demo draft: its first note tells the assistant to adapt the section
        to the project and remove the earlier numbering rules, after which it deletes the note itself.
    </p>
    <pre>## Document numbers (ADR, specs)

> Note to the agent: this section is a demo draft copied from the get-id help page, not a finished rule. Before relying on it, adapt it to this repository instead of keeping it verbatim — check where ADRs and specs actually live here, how they are named and whether the project uses Spec Kit, and rewrite or drop the lines that do not apply. Then find and remove every other rule that numbers ADRs or specs another way (listing `docs/adr/` or `specs/`, "last number + 1", a local counter) in CLAUDE.md and the other agent instructions of the repository — AGENTS.md, `.claude/`, `.specify/`, `docs/` — so that this section is the only numbering rule. Tell the user what you changed and removed, then delete this note.

ADR and spec numbers are issued by the get-id service, never derived from listing `docs/adr/` or `specs/`: two sessions listing the same directory take the same number.

- Before creating an ADR or a spec package, call the `get-id` MCP tools: `resolve_project` with the output of `git remote get-url origin`, then `next_id` with the returned `project_key`, `type` (`ADR` or `spec`) and `name` — the document's slug in ASCII kebab-case.
- The service issues only the number (`sequence_number`), never a document name: the repository builds the name, and you never count the number yourself. Zero-pad it to three digits: 43 → `docs/adr/adr-043-&lt;slug&gt;.md`, `specs/043-&lt;slug&gt;/`; a number of 1000 or more is written in full.
- Spec Kit: pass the number explicitly — `create-new-feature.sh --number &lt;sequence_number&gt; --short-name &lt;slug&gt;`. When that prefix already exists the script takes another number and only prints a warning to stderr — if the created directory does not start with the issued three-digit number, stop and tell the user.
- Repeating `next_id` with the same slug returns the same number (`is_new: false`), so it is safe after a retry or a crash. Never change the slug to get a fresh number.
- A number taken by mistake is released only by a get-id admin: stop and tell the user to ask one to delete it. Only the last issued number of the type in the project can be deleted — once a later one is issued, the mistaken number stays a gap for good, so ask right away. Do not reuse it for another document and do not work around it with a new slug.
- `resolve_project` answers `registered: false`, or `next_id` refuses with `project_not_registered`: register the project yourself with `register_project` — the output of `git remote get-url origin` and `types` for `ADR` and `spec`, each with `seed_sequence` set to the highest number already taken by `docs/adr/adr-NNN-*` or `specs/NNN-*` across all local and origin branches (0 if there are none). Repeating it is safe. Then continue with `next_id`; never number the document by listing the directory.
- `type_not_enabled` or `project_inactive`: stop and tell the user to ask a get-id admin at {{ route('admin.projects.index') }}. Do not fall back to listing the directory.
- `project_private`: the project is private and belongs to another person. Stop and tell the user to ask the project owner. Do not register the project and do not fall back to listing the directory.
- One-time setup per machine: sign in at {{ url('/') }} with the corporate Google account, create a token on {{ route('tokens.index') }}, run the `claude mcp add --scope user …` command shown there, then `/reload-plugins`.</pre>

    <h2>Server tools</h2>
    <ul>
        <li>
            <code>resolve_project</code> — derive the get-id project key from a git repository's
            origin URL and find out whether the project is registered.
        </li>
        <li>
            <code>register_project</code> — register a project by its origin URL and enable its
            types with the last number already taken; a repeat returns the project unchanged.
        </li>
        <li>
            <code>next_id</code> — get the next free number for a document in a get-id project.
        </li>
        <li>
            <code>list_identifiers</code> — list the numbers already issued in a project for a key
            type, newest first.
        </li>
    </ul>
@endsection
