# Git and GitHub, for the person who owns the hub

Git keeps a history of every saved change to the hub's files. GitHub keeps a copy of that
history online, in your own account, so it doubles as a backup. You do not need to learn
git: Claude runs the commands and explains each one. This page is so you know what is
happening.

## One-time setup

1. **Make a GitHub account** (free) if you do not have one. Go to <https://github.com>,
   click **Sign up**, and enter an e-mail address you read, a password, and a username
   (it becomes part of your repository's address, so something like your name or company
   is fine). GitHub e-mails you a code to confirm the address; choose the **Free** plan.
   Soon after, GitHub asks you to set up two-factor sign-in (a code from your phone):
   do it when asked, with your phone's authenticator app or text messages. Your Claude
   session cannot do this step for you, because it is your identity.
2. **Make your own copy of the kit.** Open the hub-starter template page you were given,
   click **Use this template → Create a new repository**, set yourself as the owner, give
   it a name (for example `hub`), choose **Private**, and click **Create repository**.
   GitHub shows a small "generated from …" note under its name, but it is not a fork: it
   starts its own history, shares nothing with the template afterwards, and is yours.
3. **Install Git** (the program that keeps the history):
   - Windows: <https://gitforwindows.org> (accept the defaults), or in PowerShell
     `winget install --id Git.Git -e --accept-source-agreements --accept-package-agreements`;
   - Ubuntu: `sudo apt update && sudo apt install -y git gh` (this installs the GitHub
     CLI of item 4 as well; `sudo` asks for your password).
4. **Install the GitHub CLI** (`gh`, a command that talks to your GitHub account):
   - Windows: <https://cli.github.com>, or the same `winget` line with `--id GitHub.cli`;
   - Ubuntu: the line in item 3 has already installed it.
5. **Sign in once:** run `gh auth login` in a terminal and answer: GitHub.com, HTTPS,
   **Yes** to "Authenticate Git with your GitHub credentials", and "Login with a web
   browser". It shows a code; paste it into the page that opens. On a server without a
   screen no page opens: open <https://github.com/login/device> on your PC and type the
   code there (see "A server without a screen" in the Linux install guide).
6. **Tell git who you are** (it labels each saved change with this):

   ```
   git config --global user.name "Your Name"
   git config --global user.email "you@example.com"
   ```

7. **Download your copy** ("clone" it) to the folder the web server will use:
   - Windows: `gh repo clone <you>/<repo> C:/hub`
   - Linux: `sudo mkdir -p /var/www/hub && sudo chown $USER:$USER /var/www/hub`, then
     `gh repo clone <you>/<repo> /var/www/hub`

## The commands that matter

Run them inside the clone folder.

| Command | What it does |
|---|---|
| `git status` | Shows which files changed since the last save. |
| `git add -A` | Picks up every change (new, edited and deleted files) for the next save. |
| `git commit -m "what changed"` | Saves a snapshot of those changes, with a short note. |
| `git push` | Sends your saved snapshots to GitHub. |
| `git pull` | Fetches snapshots saved from another computer. |

The everyday save is `git add -A && git commit -m "what changed"` followed by `git push`.
(Windows PowerShell 5.1 does not understand `&&`: run `git add -A` and the commit as two
lines.)

## A second computer

Clone again on the other computer (step 7 above). Then copy `includes/secrets.php` across
by hand, for example on a USB stick: it holds passwords, so it is never in git. The
database is not in git either: the second computer needs its own (step 3 of `HANDOFF.md`)
or a copy made with `mysqldump`.

Before working on either computer, `git pull`; after, commit and `git push`. On a Linux
server, run the permission lines from section 4 of
[install-linux.md](install-linux.md#4-folder-permissions) after every `git pull`.

Moving the hub from your own computer to a server for other people is the same idea,
plus a copy of the database: see "Moving to a server later" in the install guide for
your system.

## Never commit

- `includes/secrets.php` (passwords; already in `.gitignore`);
- `uploads/` (files people upload; already in `.gitignore`);
- anything else with a password, key or customer data in it, including database backups.
  Keep backups outside the clone folder.

`.gitignore` is the list of files git leaves alone. If `git status` ever shows
`secrets.php`, stop and ask Claude why.

## If in doubt

Ask Claude: **"save my work to GitHub"**. Other useful requests: "what changed since my
last save?", "undo my changes to `<file>`", "show me the last ten saves".

## Something went wrong

- **`git push` says "rejected" or "fetch first":** GitHub has snapshots this computer has
  not seen. Run `git pull`, then `git push` again.
- **`git pull` says "Your local changes would be overwritten":** run `git stash` (puts your
  unsaved changes aside), `git pull`, then `git stash pop` (brings them back).
- **"Author identity unknown":** repeat step 6 of the setup.
- **"LF will be replaced by CRLF the next time Git touches it":** Git for Windows prints
  this warning for files Claude writes; it is harmless, so ignore it.
- **"Permission denied" or a sign-in prompt:** run `gh auth login` again, then
  `gh auth setup-git`.
- **Anything else:** copy the message to Claude and ask what it means before trying
  anything that deletes.
