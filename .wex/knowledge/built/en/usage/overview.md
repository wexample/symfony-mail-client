## What is kept

| Entity | Table | |
|---|---|---|
| `MailAccount` | `mail_account` | A mailbox mails are read from: its owner, its credential (gone, the account and its mails stay), its address. One per mailbox credential, added the first time a sync asks for it. |
| `MailFolder` | `mail_folder` | A folder of an account as far as read: its UIDVALIDITY and the highest UID fetched. Sync bookkeeping, not a place mails are kept in. |
| `MailMessage` | `mail_message` | A mail, its owner's: subject, addresses, date, text and HTML, the Message-IDs it answers and of its thread, its attachments' count, read or not. Unique per owner by its fingerprint — `mid:<message-id>`, or `sha256:<source>` without one. |
| `MailMessageSource` | `mail_message_source` | The mail as it arrived, bytes, apart so that a list never loads it. |
| `MailMessageLocation` | `mail_message_location` | Where a mail was found: a folder, a UID, the server's flags then. A mail in two folders or two accounts has two. |

## Fetching

```bash
bin/console mail-client:sync --dry-run                        # what each account holds above what was read
bin/console mail-client:sync                                  # every account's INBOX
bin/console mail-client:sync ada@example.com --folder='[Gmail]/Sent Mail' --limit=200
```

The new mails of a folder — above its highest UID read — are fetched oldest first, twenty at a time, each chunk saved before the next is asked: a sync stopped, or held to `--limit`, goes on from there the next time. A mail already here is not stored again; only where it was found is added. Its UIDVALIDITY changed, a folder is read again from the start, its mails recognized by their fingerprint.

Fetching peeks: the server's `\Seen` is not set, and nothing else changes there.

From code, `MailSyncService::syncFolder($account, 'INBOX', limit: 50)` returns a `MailSyncResult` — what was pending, fetched, new, already known, and what could not be read of a mail (its source is kept all the same).

The sync of a folder is one session with its mail server (symfony-remote-imap's `ImapConnector::session()`), opened and closed around it. While the app reports its calls, it is told as one of them — the server, how long it lasted, what went over the wire —, whatever the number of mails it brought.

## Reading

`MailMessageRepository` reads an owner's mails, every account mixed, the newest first: `findOfOwner($owner, $query, $limit, $offset)` and `countOfOwner()` for what a list shows (`MailMessageQuery`: a view — `all`, `unread`, `unsorted` (no label, left to sort by hand), `trash` — and maybe a label; the trash shows only in its own view), `countViews()` and `countByLabel()` — total and unread, the trash left out — for what a menu counts, `findOneOfOwner($id, $owner)` — another's is none —, `findLabelPaths($message)`, and `findAccountAddresses($message)`, the addresses a mail was received at.

## Filters written elsewhere

An owner's Thunderbird filters are kept as `MailFilter` (`mail_filter`): the rule as written (`raw`) and as read — its conditions (`field`, `operator`, `value`), whether `any` or `all` must hold, its actions (`type`, `value`, and for a folder its path: `mailbox://nobody@Local%20Folders/PERSO/LOGEMENT` → `PERSO/LOGEMENT`) —, the address whose mails it sorted, its place among its source's. Nothing applies them yet: they are what sorting here starts from, their folders what labels it.

```bash
bin/console mail-client:import:thunderbird-filters <profile-or-copy> <owner> --prefs=<profile>/prefs.js
bin/console mail-client:import:thunderbird-filters <old-profile> <owner> --source=thunderbird-2024 --prefs=<old-profile>/prefs.js
```

Each `msgFilterRules.dat` under the directory is a source, named after its directory under `--source` (`thunderbird/ImapMail/imap.gmail.com`); imported again, its rules are replaced. The `prefs.js` given say which address each directory read — several, the first to tell wins, an old profile's naming accounts since removed.

## Mails kept on disk

A directory of `.eml`, or a Thunderbird profile's Local Folders, comes in once as an archive: an account of its own, `archive:<name>`, with no credential and never synced, whose folders keep the directories' structure. Read only; imported twice, it adds nothing — a mail already here gains a place, not a copy.

```bash
bin/console mail-client:import:archive eml <directory> <owner> master --strip=1 --dry-run   # `<year>/<folder>/*.eml`: the year left out
bin/console mail-client:import:archive mbox '<profile>/Mail/Local Folders' <owner> thunderbird
```

`--dry-run` reads everything and says what would be new, and its size, against what is already here. A mbox is read a mail at a time (`MboxHelper`): a mail starts on a bare `From ` line — Thunderbird's IMAP offline stores write it right after the mail before — or a dated one, and that envelope line is left out. Its folder is its path, `.sbd` dropped (`PERSO.sbd/SANTE` → `PERSO/SANTE`); `Trash`, `SPAM`, `CODES` and `Unsent Messages` are left out at any depth unless `--exclude` says otherwise, and so is a mail Thunderbird removed but did not compact away yet (`X-Mozilla-Status` 0x0008) — its read state (0x0001) is kept. Directories starting with a dot are left out. A mail in an archive has no UID: its place in its folder stands for one.

The sync and the imports read a mail the same way (`MailMessageImportService`): its fields, its source, recognized by its fingerprint.

## Labels and rules

What a mail is about is a `MailLabel` (`mail_label`), its owner's, a path (`PERSO/SANTE`) whose parents read in it. A mail will wear as many as it needs, whatever account brought it.

A `MailRule` (`mail_rule`) sorts the owner's mails: when any — or all — of its conditions hold, it puts its label on, marks the mail read, or puts it in the trash. It holds for every account but those it excludes (`excludedAddresses`): written once, not once an account.

```bash
bin/console mail-client:rules:build <owner> --dry-run   # what the imported filters make
bin/console mail-client:rules:build <owner>
```

The owner's imported filters make one rule per thing done — a label, marking read, the trash —, their conditions gathered without repeats, the filters they come from kept (`origins`). A filter asking all of several conditions cannot join a rule asking any: it stays a rule of its own. Filters touching only junk scores are left out. Built again, the rules made from filters (`origin: filters`) are made again; those written here stay. Nothing applies the rules yet.

## Sorting

```bash
bin/console mail-client:sort <owner> --dry-run   # what it would do
bin/console mail-client:sort <owner>             # the mails not sorted yet
bin/console mail-client:sort <owner> --all       # every mail again
```

A mail gets the labels of the folders it was found in, then those of the rules it meets, in their order — labels add up, as Gmail's do: two rules, two labels. A folder sorted by its owner (`PERSO/SANTE`) gives its path; one every mailbox has gives one label whatever its name (`Envoyés`, `Brouillons`, `Suivis`); one saying nothing of a mail (`INBOX`, `[Gmail]/Tous les messages`, a year under `Archives`), or a trash, gives none (`MailFolderLabelHelper`, IMAP's UTF-7 names read). A rule holds unless every account the mail came through is one it excludes; marking read sets `seen`, the trash sets `trashedAt` — nothing is deleted. A mail labelled by nothing nor thrown away is left to sort by hand.

Each label a mail wears says why (`MailMessageLabel`): a rule — which —, its folder, or its owner. `--all` takes back the rules' labels first and puts them again; the folders' and the owner's stay. The sync and the archive imports sort what they bring.

The conditions read the mail as Thunderbird does (`MailRuleHelper`): `from` the sender as written, `all addresses` the sender and every recipient, `body` the text; `contains`, `doesn't contain`, `is`, `isn't`, `begins with`, `ends with`, without case. A custom header, an address book, or a value left empty never holds.
