{{-- Spec 006, FR-019. CSS only, opened by hover and by keyboard focus: the host serves no script bundle. --}}
<span class="hint" tabindex="0" aria-describedby="privacy-hint">
    <span class="hint-mark" aria-hidden="true">?</span>
    <span class="hint-text" id="privacy-hint" role="tooltip">
        This switch is shown only to the person who created the project, and only on their own projects:
        other administrators never see it.
        A private project is hidden from every other administrator — it is missing from their project lists,
        its page answers "not found" even by a direct link, and its requests are left out of their request log.
        Another person's token gets no numbers for it: resolving the repository, requesting a number, listing
        numbers and registering the repository again are all refused with <code>project_private</code>.
        You keep working with it as before, and you can make it public again here at any time.
    </span>
</span>
