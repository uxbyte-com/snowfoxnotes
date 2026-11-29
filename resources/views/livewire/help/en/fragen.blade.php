<dl class="help-faq">
    <dt>Do I have to press “Save” anywhere?</dt>
    <dd>No. Every change is saved to your server shortly after you type.</dd>

    <dt>Where is my data?</dt>
    <dd>
        Only on the server this instance runs on: notes in a database, images, attachments and PDFs as files next to
        it. Only if an admin chooses Mistral for scans do PDFs with scanned pages go there to be read. If you use the AI-Assistant, the content needed for that goes to the
        service an admin has chosen – with your own server, it stays with you. And if you connect an AI over MCP, it
        reads what you allow it to.
    </dd>

    <dt>I deleted something by accident.</dt>
    <dd>
        Look in the <a href="#versionen">Trash</a> – everything can be restored from there until the period runs out.
        If you only overwrote text, the <a href="#versionen">version history</a> helps.
    </dd>

    <dt>At the top it says “Not saved – the server can’t be reached right now”.</dt>
    <dd>
        Don’t worry: your text stays in the editor and is sent again at growing intervals until it works. Try not to
        close the page in the meantime.
    </dd>

    <dt>At the top it says “This note was changed elsewhere in the meantime”.</dt>
    <dd>
        Someone (or you on another device) edited the same note at the same time. Your text applies; the other state
        is in the version history and can be restored from there.
    </dd>

    <dt>I don’t see any buttons for creating or editing.</dt>
    <dd>Your account has the role <strong>Reader</strong>. An admin can change that under Settings → Members.</dd>

    <dt>The AI-Assistant is missing or doesn’t answer.</dt>
    <dd>
        Either it is still off (Settings → AI-Assistant, admins only: choose a service), or your account may not use the AI
        (the “May use AI” checkbox under Settings → Members). With “Test”, an admin checks whether access and model work.
    </dd>

    <dt>Search doesn’t find anything in my PDF.</dt>
    <dd>
        For that, the PDF has to be read, and the panel next to it shows how far that has got. Text in a PDF takes
        seconds. Scans take longer and, when recognized in the browser, need the app open on a computer. With text
        recognition set to “Off”, scans stay without text. It only happens while the app is
        open.
    </dd>

    <dt>A note is missing in the offline view.</dt>
    <dd>
        Offline, only what you marked as <em>Available offline</em> on this device is kept ready – or everything, if
        you chose “Everything” under Settings → This device.
    </dd>

    <dt>The app icon on the home screen hasn’t changed.</dt>
    <dd>An icon that is already on the home screen stays as it is. Remove it and add the app to the home screen again.</dd>

    <dt>I forgot my password.</dt>
    <dd>
        If you have a confirmed email address under Settings → Account, click <em>Forgot password?</em> on the sign-in
        page – you get a link that is valid for one hour. Otherwise an admin sets a new one for you under Settings →
        Members. If the only admin is locked out, the command line on the server helps:
        <code>php artisan notes:account:password "Name"</code> asks for the new password, hidden.
    </dd>

    <dt>My phone with the authenticator app is gone.</dt>
    <dd>
        Sign in with one of your recovery codes and set up two-factor sign-in again under Settings → Account. If you
        have no codes left, an admin turns it off for you under Settings → Members. If it’s the only admin, this helps
        on the server: <code>php artisan notes:account:2fa-off "Name"</code>.
    </dd>

    <dt>How do I move to another server?</dt>
    <dd>
        Download the ZIP backup under Settings → Backup and import, set up the new instance and import the backup there
        as an admin. Notes, folders, files, versions and annotations come along.
    </dd>

    <dt>Does the app work in every browser?</dt>
    <dd>
        In all current browsers – Safari, Chrome, Edge and Firefox, on computers and phones alike. For the offline view
        and installing it as an app, the instance should be reachable over HTTPS.
    </dd>
</dl>
