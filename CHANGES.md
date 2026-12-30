# Changes

One number for all of Rushes: the pages, the helper's code, Rushes Helper and
Rushes Watcher (`app/VERSION`; see [DEVELOPING.md](DEVELOPING.md#versions)).

## 0.18.31

Nothing waits behind something else, and nothing opens empty.

- **Pages no longer queue up.** Rushes kept the sign-in locked until a page was done, so every click waited for the slowest thing still running: Tidy up stood empty for seconds while File in's questions were worked out. The lock is let go at once. In a test with a 4 second job running, a page came after 0.004 seconds instead of 3.7.
- **Tidy up no longer starts File in's reading.** It is done when File in is opened.
- **Loading looks the same on every page:** grey lines where the rows will be, and after three seconds a line that says it is still waiting. The drives in the side menu are there at once, as they were last time.
- **Nothing untrue while loading.** A drive's page opened by its address was called Overview, and Ingest said the helper was not running, before Rushes knew.
- **File in shows names, not pictures.** In an old folder of finished videos they say more, and come at once.
- **File in: Remove.** The folder goes to Recently Removed; Back brings it back. If any of its videos has no other copy in the archive, Rushes says how many first, and where else it knows one.

## 0.18.30

File in asks one question at a time, with pictures.

- **One folder, one question.** What is in it (pictures, made as you look), and the likeliest departments as buttons: the one its name says, or where some of its videos already are. One press, and the next one comes. Back takes the last answer back, Skip leaves the folder where it is.
- **As few questions as say everything.** A folder of years and months is asked about once, whole; Look inside asks about each folder in it instead. On a real server of 58,500 files: 13 questions, not 141.
- **Big groups, answered once.** Motion graphics, fonts and branding can be kept together in a folder of their own beside the departments, Shared. Photos and caches: look inside, or leave them.
- **What is filed already is not filed twice.** A video a department has (same name and size) stays where it is, and the review says how many.
- **Nothing has moved yet** is always in view, with what is ready, until Review and move. Placing folders by dragging is still there, under Place yourself, and says where each folder will really be.
- **Put back asks first**, and says how many files go back. One press used to start it, on 318,793 files.

## 0.18.29

The Describe page, made clear: is it working, when will it be done, does it need you.

- **One place for what is going on.** The folder being worked on, two bars (previews, then descriptions) and the day the previews are ready. The bar counts the previews there already: "141 of 3,714" looked like 4% on a folder that was 70% done. Everything else that stood there is under Details.
- **"3 things need you".** One amber line that opens into plain sentences, each with its button: previews that could not be made, older descriptions, folders not on the list. With nothing to do, it is not there. A folder left out on purpose has Not now, and is mentioned again in a month.
- **+ Add folder** is one window, in place of three ways side by side: what is missing first, where each folder stands, a box to find one by name. One press adds it.
- **A calmer list.** One line a folder: videos, size, roughly how long. Start now is in the ⋯ menu; finished folders are one line at the bottom.
- **Fixed: a row's buttons did nothing** since 0.18.26 (its details, Start now, Try again, everything in ⋯). The row no longer knew its folder.
- **Fixed:** a folder that joined the list by itself still stood under "not on the list" until the page was opened again.

## 0.18.28

Search by file name is as fast as it was meant to be.

- **The fault.** 0.18.27 made finding by what is in the picture 30 times faster, but finding by name got no faster, and a common word took 7 seconds. For every file found, Rushes read the whole list of named people again to say who is in it, and it did that for all the files found, not only the 120 shown.
- **Fixed twice.** Who is in a file is now looked up by the file; and who is in it, its still and its versions are worked out only for the files being shown. Measured on a copy of a real archive: 728 ms to 11 for one word, 1,136 to 71 for two, about 7 seconds to under half a second for a word 40,000 files have.
- While scrolling, files of the same size or name are never shown twice or left out.
- The speed check now has named people in it.

## 0.18.27

Search is several times faster, and its results go on as you scroll.

- **Search looks words up instead of reading everything.** Every search read all the descriptions and every file name from first to last: one to two and a half seconds with 250,000 descriptions and 930,000 files. Now two indexes, like the one at the back of a book, say where each word is. On a pretend archive of that size, searches for ordinary words went from about 1.2 seconds to about 0.2, with exactly the same results. A word that a very large part of the archive has gains less.
- **The indexes make themselves** in the background in the first minutes after the update, and are kept right as files come, move and go. Until they are whole Search works as before. They take about 170 MB.
- **No more page numbers.** The next results load as you scroll, and with small pictures the window fills by itself. The foot of the list says how many are shown, of how many. What plays keeps playing, what is picked stays picked, and Back from a folder returns to the same place in the list.
- In the large view, › goes on past the last result loaded.
- A file name in a broken encoding no longer empties a whole search.
- A new check compares Search with and without the indexes, and fails if an answer differs or if Search ever reads everything again.

## 0.18.26

A goal, not a to-do list: Rushes finishes what it started, and says what it could not.

- **The fault.** Two departments were marked done in the autumn with thousands of videos that had no preview (the share dropped during the run; that part was fixed in 0.13.58), and nothing ever took them up again. Footage filed into a department later, like a shoot brought in this month, was never made playable or described. The page said "now" beside them the whole time.
- **Each folder on the Describe list has a goal:** every video plays and is described. Once a minute Rushes measures the gap, and a finished folder that is short of it is asked for again by itself. Try again is no longer needed for that.
- **New footage in a department already done is taken up** within minutes of Search seeing it.
- **Patient, never for ever.** After a run that made nothing new, the next is an hour later, then a day, then a week. After that the folder is left, and its row says **needs you**, with how many videos have no preview and why.
- **The whole shelf is the goal.** The archive's "Playable and described" switch is now on unless you turn it off, so a department nobody put on the list goes on it by itself. A drive kept where it is stays off until you switch it on.
- **The page says what is true.** "now" only while something is being made or described; "next", "waits" (with the date of the next try) and "needs you" for the rest. The top bar says "Waiting to describe" when nothing is being described.
- **Not finished**, on top of Overview: what was started and left part-way, each with one button: a server brought in and not filed yet (named, with how many files wait), folders the list had to leave, a late backup.
- **What needs you stands out:** amber pills in the side menu and an amber row or panel on the pages. Describe has a mark too: a tick at the goal, a percentage on the way, amber only for folders Rushes had to leave.
- A video with a date in the future (a camera's clock set wrong) is no longer "still arriving" on every run.
- A folder's count of previews no longer drops for a moment while the share is busy (7,085 read as 136 during a long run): a count where most vanish at once is not believed for an hour.

## 0.18.25

Bring in, as one page.

- **From lists every drive.** Any drive, server or folder of photos Rushes sees can be chosen, whatever Setup says of it. This is the fault that showed as "I can't copy from the other server": where drives are left on their own, the page only offered the archive, and **Bring in…** on a drive opened a page that could not show it.
- **A drive that is not in Search yet says so**, with one button, **Add to Search**: it stays where it is and nothing on it is copied or moved. Its folders appear once Rushes has read it.
- **One list in place of three boxes.** Tick the folders; each row shows where it will go, with the department and the year Rushes proposes. Change either on the row. Each row has its own department, so folders for several departments go in one Copy ("+ Another department" is gone).
- **Amber only where it is unsure:** a ticked row with no department says "department?", and Copy stays grey until it has one.
- **One status line:** how many folders are ticked, how big they are, and how much room the archive has.
- **Folders already brought in are folded** into one green line, so nothing is copied twice by mistake.
- **The menu says Bring in** (it said Copying), under Across all drives and under each drive. The archive's own line is still Back up. Where Setup copies drives in whole, the page stays Copying as it was.
- Only one line of the side menu is lit at a time: a drive's own page no longer lights the line under Across all drives too.

## 0.18.24

File in, in the new page shape: what needs you first, the rest folded.

- **Check guesses.** A folder whose name looks like a department's is a row: stills of what is in it (where Rushes has described it), its name, size and where it is, the department Rushes proposes and the year written in its path. Change either, then **Yes** or **Skip**; **Show in Finder** opens it.
- **Only what you said yes to moves.** Until now Rushes placed its guesses by itself, and Move moved them whether you had checked them or not. Now nothing is in the plan until you press Yes, and the button says so: **Move checked**. What an older version placed by itself is asked about again.
- **The sure ones in one press.** Folders with exactly a department's name are one line with one button, **Place them**.
- **The same folder kept in several places is one decision.** Same name, same file names and sizes: the row says in how many places, and **Yes, keep one** files one; the others go to Recently Removed when you say yes to the move. Nothing is deleted, and Undo in Tidy up puts them back.
- **The year you choose is the year it is filed under**, whatever the clips' dates say.
- **One status line:** how many guesses are left to check, how many Rushes is sure of, how many you checked. Green when nothing is left.
- **By hand** (the two panes) is folded under it, for folders with no department in their name. **As a list** is a link there. The row of tabs is gone: File in and Tidy up are lines in the side menu.
- The page's name is said once, on top; under it is one sentence saying what the page is for.

## 0.18.23

One way around: the side menu.

- **A drive opens in the side menu.** Under its name are its own pages: Tidy up, File in, Rescue, Duplicates, Cache, Back up. One drive is open at a time: the one whose page you are on, or the one you opened last.
- **Every line says whether it needs you.** A number in amber is what waits (files not in a job folder yet, broken files, editing cache files, a late backup); a green tick means nothing does, so there is no need to look. The drive carries the mark too, so it shows before the drive is opened. A line Rushes does not count (Tidy up, Duplicates) has no mark, rather than a tick it cannot stand behind.
- **The bar of tabs on top of a drive's pages is gone.** It was a second way around, and only some pages had it, so Cache looked like two pages depending on how it was opened. On top is now where you are: the drive, then the page.
- **Two named groups in the menu:** Drives, and Across all drives.
- **Show in Finder** on a folder opened in Search, on a file's details in Search, and on each folder of a drive's page. It works on the Mac Rushes runs on, so the button is shown only there. The button is grey while Finder is opened and says "✓ Shown".

## 0.18.22

- **The top bar no longer says "Describing" when nothing is being described.** A folder asked for more than once (a folder of photos is, every night) was counted as waiting for each of its old requests, so the bar said "Describing · 7 folders with previews ready" for days after the last one was done. A folder now waits only for its newest request, and when the helper has looked since and found nothing to describe, nothing is said to wait.
- **Unclear faces go last.** Some groups in People are not one person but a gathering of what the face finder half saw: faces side-on, blurred, in sunglasses, drawn ones, now and then a hand. They are marked "unclear faces" and listed at the end of the unnamed, so the people worth naming come first. Measured on a real archive: every group a person had named was well above the line, and none of them is affected. Nothing is thrown away.
- **Copy path, on a folder opened in Search.** The bar that shows where you are (VIDEOS › Education › 2016 › …) has a button that copies the folder's path, as your computer sees it, to go to it in Finder (Go to Folder, ⇧⌘G, paste).
- **"The archive is slow: checking every 10 s"**, where the top bar said "asking". The check of words now refuses "asking" as something Rushes does.

## 0.18.21

One word for one thing.

- **Preview**, everywhere. The small copy of a video that plays in Search was a "proxy" in Describe and Setup, a "preview" in the top bar and "a light copy" in between. It is a preview on every page now; "playable" stays for what a video is once it has one.
- **Rushes**, where pages said "the archive machine": it meant the computer Rushes itself runs on, which makes the previews. The **helper** is the part that copies and describes, and is called only that.
- **Organize, catalog:** one spelling.
- **The shelf** is one thing, the folder the departments live in. A department's own folder is no longer called a shelf too.
- **Buttons of one to three words on every page**, not only in Manage: Setup, Search, Rescue, Reorganize and a pull's page. The check that reads every button now reads every page.
- **The number on a drive's tab says what it counts** when the mouse rests on it ("58,531 files not in a job folder yet").
- A new check reads what every page shows and fails on a word Rushes does not use, so the old ones do not come back.

## 0.18.20

One look for everything of a kind.

- **Every drive's card shows the same four lines, in the same order:** Videos playable, Videos described, Photos described, Faces read. Before, the archive showed two lines that counted videos only, and a folder of photos showed three others, so two cards could not be read side by side and the archive's photos were not counted anywhere. A kind a drive has none of says "none".
- **Under every drive's name, the same two things:** what it is, and what Rushes does with it ("the archive · everything is kept here", "drive plugged in · read where it is").
- **"Files not in a job folder yet"**, where a card said "files waiting to be filed": they are in the archive and in Search, but not in a department, year and job folder. The line now opens File in.
- **A folder of photos has the same icon** in the side menu as on its card.
- **Buttons are one to three words**; what each does is said in its title. Put back, Go to Overview, Test fingerprints, Compare descriptions, Choose file…, Remove, Remove name, Keep described, Describe it, Make the archive…, Connect now, Add to Search, Bring in…, Start now. A check now reads every button written in Manage and fails on a longer one.
- **Overview does not repeat the top bar:** with one thing running, it is said once, in the top bar. Overview lists what is running when there are several, and says so when there is nothing.
- **Describe:** "35 could not be made (each is listed under its folder, with the reason) · 6 were still being copied: tried again by themselves in two hours", where it said "35 failed · 6 were still arriving: they are made by themselves on a run two hours later".

## 0.18.19

- **A page per person.** In People, **Open** on a named person shows everything under that name on one page, by the group it came in with: the group you named, then each group joined to it, by you or by Rushes. **Remove group** takes a whole wrong group out in one press; the **×** on a face takes out that one face. Both can be undone, and a group removed is not joined to that person again. Before, checking what Rushes had joined to someone meant going through the long list one group at a time.
- **Maybe also**, at the foot of that page: the groups that look like this person but not enough for Rushes to join by itself. **Add** joins one. So a person is completed from their own page, not by hunting through every unnamed group.
- **Unnamed**, not "To name": most unnamed groups are passers-by, and a group with no name does nothing and is never in Search. The count is no longer shown in the menu as work waiting. The list is compact: eight small faces a row, the rest on asking, about three times as many groups a screen.

## 0.18.18

- **Any file in Search can go into a pull**, a photo in a folder of photos and a file on a drive too. Before, a pull took only files inside the archive, so **Add to pull** was missing on everything Rushes reads where it is. The file stays on its drive; the pull says which drive it is on. **Copy to work on**, the list of where the clips are and the files for Premiere, Final Cut and Resolve take it from there. A clip whose drive is not connected is marked and left out of a copy until the drive is back. In the Viewer a pull still keeps to the archive's own files.
- **Faces read**, on a folder of photos' card: how far the faces of its described photos are read on the photos themselves (0.18.17). Described and faces read are two steps; the card showed only the first.

## 0.18.17

- **Faces in photos are read from the photo itself.** Before, Rushes looked for faces on a photo's small preview (700 pixels wide), where a face at an event is about 22 pixels wide: too small to tell people apart, so most photos kept no face at all and a search by a person's name missed them. Measured on a real folder of photos: 159 photos gave 60 faces from their previews and 484 from the photos. Photos already looked at are looked at again, in the background, shown in the top bar; a photo whose drive is away waits for it.
- **A named person collects their own faces.** Naming someone was a reference Rushes hardly used: a new face was compared with the person's *average* face. Now every group of faces is compared with the person's real faces, and one alike enough joins them by itself. Activity says how many were joined and in how many more files. The less alike are offered in People ("Is this …?"), as before. Never a child's group, and never one you separated from that person.
- **Not …, on the picture.** While Search shows a named person's files, each picture has a button with their name (**Not Ana**). One press takes that file out of their results, and Rushes learns from it: faces like the ones in that file stop joining that person. **Put back**, on the same button, undoes it. The file itself is never touched.
- A name given, a group joined or a file taken out is acted on within about five minutes, not at the next hourly look.

## 0.18.16

- **A pull you choose shows its clips.** Before, choosing a pull in Search, the Viewer or the Premiere panel showed nothing: the page still said "Start typing", and **Clips** was only a list of file names. Now the pull's clips fill the page as a search's results do, in the pull's order, with the same preview, details and button to take one out. The line on top says which pull and how many.
- **Back to search** (the Clips button, while the pull is shown) leaves it. So does typing in the search box; the pull stays loaded in the bar, to keep adding to it.

## 0.18.15 — December 2026

- **A drive's Overview, closer to what was drawn:**
  - **The drive's name is said once**, on its bar; the second heading under it is gone.
  - **Health is a badge on the card.** "✓ Healthy" when nothing needs you (hover says what was checked). When something does, the badge says how many, and the Health box appears with them. No more box saying that nothing is wrong.
  - **In Search is a switch.** Off: Rushes stops listing the drive (what "Remove from Rushes" did; that line left the ⋯ menu). Nothing on the drive is touched.
  - **Folders has an arrow**, and no "count again": the page counts again by itself when the list of files changes.
  - The settings box is its own tidy rows.
- **Read again**, under ⋯: Rushes reads the drive's files again, now. It was only there for folders of photos.
- **A list that is out of date says so.** When Rushes lists more on a drive than the drive holds (files left it without Rushes), the card says it, with **Read again**. This is what kept "_Recently Removed · 2,983 files" in Folders after it was deleted.
- An open drive page keeps its numbers current (room, counts) without being opened again.

## 0.18.14 — December 2026

- **A drive's Overview page, made again.** It was four long buttons in a row ("Keep playable and described", "Previews and descriptions, in order", "Remove from Rushes", "Make this the archive…"), a table, and Recently Removed at the very bottom. Now, top to bottom:
  - **A card:** what the drive holds, a bar for how full it is (red from 90%), how much of it is playable and described, and **one next step** when there is one. A drive that is nearly full says so, with **Bring in**.
  - **Recently Removed**, right under it, only when something is in it.
  - **This drive in Rushes:** its everyday settings, one line each with a sentence saying what it is. "Playable and described" is a **switch**; "Order of work" has **Set order**; a folder of photos has **Look now**.
  - **Health**, as before.
  - **Folders**, folded, with how many there are; the three levels of the folder you are in are inside it.
  - **⋯** in the card's corner holds the rare and the heavy: Remove from Rushes, Make this the archive…, Count again.
- A button is one to three words; what it does is the sentence beside it.

## 0.18.13 — December 2026

- **A button that starts a job stays grey until the job is over.** Delete All went grey, then came back at the next redraw of its box while the job still ran; pressed again, the job ran twice. It is now one rule for every such button: grey, and saying what is happening ("deleting…"), while its job runs or waits its turn, however often the page is drawn again. Two new checks hold it: one proves the rule, the other fails if a button starts a job without being marked for it.
- **After a folder left a drive, or its Recently Removed was deleted, the drive was not read again.** Its Folders table still showed "_Recently Removed · 2,983 files" a day later, and the Copy page still listed folders that were gone. Now that drive is read again straight after, and only that drive.
- **Delete All says what it did, where you pressed it:** "Deleted for good … 2,983 files (1,574 GB); the drive now has 1,610 GB free", in the Recently Removed box and in Activity. The pop-up says the files do not go to the Mac's Trash. The emptied `_Recently Removed` folder is taken away, with the `._` and `.DS_Store` files Finder leaves in it.
- **On a drive's Copy page:**
  - **Recently Removed with Delete All** is there too, under Copied.
  - **Remove all N from the drive**: one press for every copied folder.
  - When the last folder is copied, the card stays: "✓ All 26 folders are in the archive", until you close it.
  - A folder already copied says "copied ✓" in the middle box.
- **A drive's Overview: Folders is folded** until you open it.
- Activity names the folders taken off a drive and the drive once ("Took A, B and 8 more of the drive").
- **GitHub runs the checks once for a pull request**, not twice.

## 0.18.12 — December 2026

- **Delete All on a drive freed nothing after folders were brought in.** It said "0 files; 3,813 kept, with no record of where they came from": it knew duplicates and cache files, not folders copied into the archive and then taken off their drive. Now those go too, each only when its copy is in the archive still, of the same size; one whose copy is missing stays, and is counted. After it, only the drive is read again, not the whole archive.
- **Buttons say what is happening, not that they are "asking".** "asking…", "asked…", "Asked ✓" were everywhere, about 70 places, and said nothing: asking whom? Now a button pressed says **starting…** (or the thing itself: **removing…**, **deleting…**, **Stopping…**), and the line after it says what comes next without the word: "✓ They go back within a minute", "starts within a minute", "Starting — the archive machine starts it within a minute".
- On the Copy page, a folder being taken off a drive says **"removing from <the drive>…"**, then **"removed from <the drive> ✓"** (it said "leaving…" and "off the drive"). A folder already chosen says "on the list".
- Activity says what was set going: "Set 24 folders of a drive to be copied into the archive", "Started a backup now", "Stopping: …".

## 0.18.11 — December 2026

- **"Remove from the drive" looked stuck.** Three things were wrong:
  - After every folder taken off a drive, Rushes read the **whole archive** again, minutes each time, though only the drive had changed. Now it reads the drive again and nothing else.
  - While that ran, every other Remove button went grey with no word why. Now they stay live: press as many as you like.
  - Pressing several did only the **last** one: each press replaced the list instead of adding to it. Now each is added, and one run takes them all.
- A folder you asked to remove says **"leaving the drive…"** in its row until it is off, then "off the drive ✓". Activity names the folders taken in one line.

## 0.18.10 — December 2026

- **No more "Sure?" on buttons.** About 35 buttons turned into "Sure? …" on the first press, grew a sentence beside them and wanted a second press. The row jumped, and the question made you doubt a press you meant. Now **one press does it**, and the page says what happened. Everything these buttons do can be undone: Recently Removed and Recover, Put back, a name taken off, a list changed back.
- **Only what cannot be undone asks**, in a small box of its own in the middle of the page, with the action named on its button ("Delete 412 GB") and Cancel beside it. The button you pressed never changes. These are: **Delete All** in Recently Removed, **Stop proxies**, forgetting an editor's computer, pairing a helper over the one paired, making another place the archive, and deleting a pull. Escape or a click outside cancels.

## 0.18.9 — December 2026

- **The Copy page, laid out again.** The thin bar on top of one long list is now three parts:
  - **A card at the top of the page**: what is being copied now, and in large type about how long is left for everything. Under the bar: percent, how much of the total, which folder and file, the speed. It says so when copying is paused or the helper is not running.
  - **Waiting**: one line a folder, its year in a box where the year is in the path (Department / [2026] / name), so the box and the place can never disagree. A year more than three years back says "check the year". × takes a folder off the list (it asks first).
  - **Copied**: folded into one line; open it to remove folders from the drive.
- **The time left never came.** The helper gives no speed for this kind of copy, so the page waited for one for ever. Rushes now measures it: what was copied over the last quarter of an hour. It needs a file or two to land before it can say.
- **A year changed in one box was not shown when you went straight to the next box.** It was saved; the line was not drawn again. Now the box is the line.

## 0.18.8 — December 2026

- **The year proposed for a folder was the oldest date in it, and wrong.** One clip from a camera whose clock was never set, a logo or a stock clip sent a 2026 job to 2016. Now it is the **latest** date its files were worked on (project files first): nothing in a job is dated after the job. A year in the folder's name still comes first, and you can still change it.
- **A folder still waiting can be fixed.** In "Asked for from this drive", each one waiting has its **year** in a box (change it, press Enter) and **Don't copy**, which takes it off the list. Not the one being copied now, and not one already copied.
- **A live bar over that list:** how much of everything asked is in the archive, the folder and file it is on, the speed, and about how long is left. It moves every few seconds, and says so when copying is paused or the helper is not running.
- **Opening a folder on the Copy page took seconds, and looked stuck.** For each folder's year, Rushes read the whole catalogue again: 37 folders, 37 readings. Now it reads only that folder's own lines. A folder opened before is shown at once when you go back to it; one opened for the first time says "Opening…".
- Limit: a folder already copied under a wrong year is not moved by this. The time left counts every file as still to copy, so it is long when much is in the archive already.

## 0.18.7 — December 2026

- **Bringing folders in from a drive, made simple.** The page had tick boxes, a list to choose from, dragging and proposals all at once. Now it is three boxes:
  - **Middle: the drive's folders.** Click one and it goes into **What to copy**, on the left (click again, or ×, takes it out). "open" looks inside a folder.
  - **Right: Where it goes.** Press **+** and choose one department. The one Rushes would propose is first in the list, marked "suggested".
  - **Copy** says how many folders, how much, and where. Each folder keeps its year (Rushes proposes it; change it on the left).
  - **+ Another department** sets those folders and their department aside, in a line under the boxes ("Ready to copy: … → department"), and empties the boxes for the next. Each line keeps its own folders and its own department, so they never mix. Copy asks for all of them.
- What it does is as before: the careful copy, nothing on the drive changes, Remove from the drive and Put back after. Gone: dragging, the tick boxes, and giving a folder another name in the archive.

## 0.18.6 — December 2026

- **Places: where the footage was shot.** A drone and a phone write the spot they filmed from in each file. Rushes now reads it, and footage shot within about 300 metres is one spot.
  - **Manage → Places** lists the spots, the busiest first: a still, how many files, the folders they are in, and a link to see it on a map. **Name it** ("Central Park"), as you name a face. Two spots given the same name are one place.
  - **Search** has a **Place** filter, and a place's name typed among the words finds its footage ("central park drone"). A file's panel says **Where it was shot**; a click shows all the footage from there.
  - Footage shot there later gets the name by itself. **Take the name off** undoes it.
  - The **Viewer** has the same filter and names (written again once a day). In the **Premiere panel**, type the place's name.
- It reads a few hundred files a minute in the background, on the Mac, with the same tool that makes the previews; Places says how far it is. Nothing is sent anywhere: the map link opens OpenStreetMap only when you click it.
- Limits: only original drone flights and phone clips say where they were shot. Finished exports, the Osmo Pocket and the cameras do not, and photos are not read yet. A drive that is away is read when it is back.

## 0.18.5 — December 2026

- **Bring folders of a drive into the archive, each where you put it.** For a drive that is filling up, with jobs for several departments on it. On the drive's page, **Copy** now opens this (before, with drives kept where they are, it offered nothing: From and To were both the archive):
  - **Left: the drive's folders**, opening like Finder's, each with its videos and its size. **Right: the departments.**
  - **Rushes proposes, you place.** A folder shows the department and year Rushes would give it (the department by its name or the folder it is in; the year in its name, or its earliest file). Click the proposal, drag the folder onto a department, or tick several and choose one. The year and the folder's name in the archive can be changed; a guess says "a guess: check it".
  - **Nothing is copied until Copy**, which says how many folders and how much, against what the archive has free.
  - **The careful copy**, straight into its place (`Department/year/name`): each file written, read back and compared. A folder already there is added to; a file already there is never replaced.
  - The page lists what was asked and how far each is. When a folder is copied whole, **Remove from the drive** takes it off, into the drive's own Recently Removed: each file only after it is checked against its copy in the archive. **Put back** undoes it; Delete All there frees the room.
- Limits: a place Rushes has copied into before is not taken twice (give the folder another name there); a file that could not be copied stays on the drive and is said.

## 0.18.4 — December 2026

- **The Viewer has everything Search has.** It was given only what is inside the archive's own folder, so a search that found 436 photos in Rushes found 10 in the Viewer: the folder of photos, the other server and the drives were left out. Now its lists carry every video and photo in Search, wherever it is, and the same question gets the same answer in Search, in the Premiere panel and in the Viewer.
- **What is outside the archive plays and opens there too.** A video plays from its preview, which Rushes keeps on the archive. A photo shows by the still Rushes described it from, and opens itself in the big view when its folder is on the archive's own server (the folder of photos). Each says which place it is in.
- A video on another server or a drive that has no preview yet is found and shown with its still and description, and says it has no preview to play.

## 0.18.3 — December 2026

- **People in the Viewer.** The Viewer (the page on the archive, for people with no Rushes) now has what Search has: the **Who is in it** and **Who is not in it** filters, a name typed among the words ("ana ruiz park"), and "Who is in it" in a file's panel, where a click on a name shows all their footage.
- It reads names only: no faces and no groups are written to the archive, and naming stays in Manage → People, signed in. Children are never named, there as here.
- The Viewer is written again once a day and after an update of Rushes, so someone named today is in the Viewer tomorrow.

## 0.18.2 — December 2026

- **Photos found by what they show were counted and listed as videos, and Images found none.** A search for "kids smiling" said Videos 2,071 and Images 0: 435 of those were photos, and the first of them was on page 6. Now:
  - **Images** searches what photos show, not only their names, and shows only photos.
  - **Videos** shows only videos, and counts only videos.
  - **Everything** has both, with the photos among the videos from the first page, not after the last video. The line above the results says how many of each ("1,636 videos · 435 photos").
- A photo found this way says "photo" on its tile, and a click picks it instead of trying to play it.
- The Viewer does the same.
- **A cache removal that meets a drive it may not write to no longer stops there.** In 0.18.1 the first such file ended the whole job part-way: files already moved stayed moved, but nothing was said in Activity and the page kept its old numbers. Now that drive is passed over and named in Activity ("1,288 left on Films: it would not be written to (Permission denied)"), the rest is moved, and the archive is read again, also when the list named files that were already gone.

## 0.18.1 — December 2026

- **Manage → Cache → Remove moved nothing, and said "Removed 0 cache files".** The page writes the list of cache files first, and that step asked whether you were signed in too late to get an answer: it took everyone for a stranger, wrote no list, and still answered "fine". The removal then found no list. Fixed; the page now also checks that the list was really written before it asks for anything.
- **Remove and Recover cannot be pressed twice.** While one runs or waits its turn both are greyed, and the button says how far it is ("Removing · 9,000 of 31,331"). A second ask is refused by the server too, so it holds with two people on the page.
- **What was not moved is said**, in Activity: how many were not there (their drive is not connected, or they were gone already) and how many the rules no longer call cache. With no list: "Nothing removed", never "Removed 0".
- **"Moving cache files aside" no longer stays up while the archive is read again** afterwards: it says "Reading the archive again, after moving cache files aside". When nothing moved, the archive is not read again at all.
- **Recently Removed is right under the buttons** on the Cache page, with Delete All, and the page says so when a removal ends.

## 0.18.0 — December 2026

- **Search tells camera footage from finished videos properly.** "Graphics & animation" had become the place for every video Rushes was not sure about: 32,000 of them on one archive, camera clips renamed by Ingest and finished videos outside an Output folder among them. The rules now, the first that fits:
  1. **A person's word.** Right-click in Search → **This is…**: Deliverable, Camera footage, Graphics & animation or Stock footage, for the files chosen or for everything in their folder. Rushes never changes it; "Let Rushes decide" takes it back. (Signed in to Manage.)
  2. **A folder or name for finished work**: Output as before, and now Final, Finales, Export, Entrega, Entregables, Deliverables; or "final" in the file's name.
  3. **Proof of a camera**: a name given by Rushes Ingest (it came off a card), a camera's own name or folder ("A CAM", "Cam 2" now too). Camera footage, whatever it looks like.
  4. **How it looks**: a video with 5 cuts or more, one at least every 15 seconds, is a Deliverable, a phone's or WhatsApp video too. With no such cuts, the camera written in the file says Camera footage.
- What is left is in **Not sure**, a group of its own, and Graphics & animation holds what is named as a graphic.
- **Every file says why**: its panel has "What it is", with the reason ("7 cuts, one every 4 s: an edited video", "named by Rushes Ingest", "said by a person").
- The cut rule needs a description: a video not described yet stays in Not sure until it is.

## 0.17.2 — December 2026

- **A share that drops and comes back is still connected.** A folder of photos (or a drive kept where it is) on a network share said "Not connected" after the share had reconnected, and its describing stopped. A share has no ID of its own, and Rushes was telling it apart by a number that changes at every mount; a share is now known by where it is. Its file list keeps one name, so nothing is listed again for it.
- **Rushes connects such a share again by itself**, as it already did for the archive: every minute for ten minutes, then every five. **Not connected** on a card is now a button that asks macOS to connect it at once, and says what it asked.

## 0.17.1 — December 2026

- **People is quick, and stays still.** Naming or discarding changes only that card: it leaves at once, the page does not jump or blink, and the button says what it is doing. With 5,000 groups every click used to ask for the whole list again (four seconds); a list now takes a fraction of a second.
- **Enter in the name box** names the group and puts the cursor in the next one.
- **"Is this …? Yes".** When the helper finds a group close to someone already named, the group offers that name: one click joins it. After a name is given, the groups that look like that person are shown right under it. Nothing is ever joined by itself.
- **Separate**, on a named person: the groups joined to them are taken apart again and go back to To name.
- **No children.** A group whose faces are mostly from shots the describing AI saw only infants, children or teens in is left out: not listed, not nameable, never in Search. The page says how many were left out. The face tools know no ages, so a child always filmed beside adults can still show: Discard is for those.
- **Faces are found while a long folder is still being described** (once an hour, quietly beside it), so People fills as a folder of photos is described, not days later.
- New groups found while you work are said ("12 new groups · show them"), never drawn under you.
- **A folder of photos says photos:** its row in Describe reads "17,377 photos · 165 videos", and its card shows how many photos are described.
- Reading one folder no longer makes every folder on the Describe list show a first guess ("7 of 40 play") for a minute.

## 0.17.0 — December 2026

- **Add a folder of photos** (Manage → Overview, under the drives). A shared folder people save pictures into, on any drive or share: paste its path and Rushes reads it where it is. Nothing in it is ever moved, changed or written.
- **It keeps itself up to date.** Rushes looks at that folder again every night from 1 am (or when the Mac next wakes), so photos saved into it without Rushes are found; Activity says what it found ("42 more than before"). **Look now for new photos** on the folder's page does it at once. Only that folder is walked, not the whole archive.
- **Its photos are described**, and only there: the rest of the archive's still images (frames of renders, graphics) stay undescribed, as before. The folder goes on the Describe list by itself, and is asked for again whenever a look finds something new; what is already described is walked past.
- **Faces in those photos** are found like any other and join People, so one name finds a person in videos and in photos.
- In Search they are under Images, like every picture.
- A photo deleted from the folder leaves Search at the next look.

## 0.16.1 — December 2026

- **People fills as the helper looks.** Faces are grouped every five minutes while the archive is gone through, not only at the end, and the page says how far it is ("Looked at 12,000 of 67,498 described files so far") and asks again by itself every minute, never under a name being typed.
- **Click a face to see who it is:** the whole still with the face marked, the video's name and folder, **Play from here** (the video, at that shot) and **Find it in Search**. Not this person is there too.
- **Not this person has an Undo.**
- **Search says who is in a clip:** its panel lists the people with a name; a click finds all their footage.
- **A name typed in the search box is that person:** "ana ruiz park" is the park footage Ana Ruiz is in. The whole name, as it was given in People; a chip under the box says it was taken as a person.

## 0.16.0 — December 2026

- **People: Rushes finds who is in the footage, and you say who they are.** After a video is described, the helper Mac looks for faces in its stills and groups the ones that look alike. Nothing is sent anywhere, and nobody is named by Rushes.
- **Manage → People** (new, after Describe): a group shows there once it is in more than one video. **Name** it; **Discard** it (it never comes back); click a face that does not belong and **Not this person**; give the name someone already has to join two groups (**Same person**); **Forget the name** or **Bring back** to undo. Every action says what it did.
- **Search → Filters: "Who is in it" and "Who is not in it"**, with the people who have a name. A face nobody named is never in Search. "Not in it" means Rushes did not find them (turned away, very small, between two stills): look before you publish.
- The step shows in the top bar ("Finding faces") and in Activity. It runs when describing is idle and nothing is being copied, and stops at once for either.
- The parts, named with their licenses in CREDITS.md and the parts list: OpenCV (Apache-2.0), NumPy (BSD-3-Clause), and two models from OpenCV's model zoo: YuNet (MIT, © 2020 Shiqi Yu) and SFace (Apache-2.0), 38 MB, downloaded once from github.com and checked against their fingerprints.
- Not yet: these filters in the Viewer.

## 0.15.13 — December 2026

- **The Viewer downloads for real**, in Chrome and Edge. Under a clip: **Download preview** (the light MP4) and **Download original** (the file itself, with its size). The person chooses each time.
- **Download all**, on a pull: previews or originals, with what each weighs, into one folder the person chooses. Each file's progress is shown; a name already in that folder is never written over.
- **"Allow downloads", asked once on a computer and only when a Download button is pressed.** The browser needs the person's leave to read the archive: they choose the archive's folder in the browser's own window, and the Viewer checks it is the right one and says so when it is not. Someone who only searches and sends a pull is never asked. The archive is opened to read; nothing is written to it.
- Where the browser cannot do this (Safari, Firefox), the earlier instructions stay.

## 0.15.12 — December 2026

- **Clips start muted**, in Search, in the Premiere panel and in the Viewer. The speaker in the player turns the sound on, and Rushes remembers it in that browser until you mute again.
- **The Viewer has Open folder**, as Search and the Premiere panel do.
- **The Viewer can delete a pull.** In the Pulls menu each pull has a ✕: one click asks, the second deletes. Only the list goes; no file is touched.
- **The Viewer's Download button looks like a button.** It was drawn as a small square with a sentence squeezed inside.

## 0.15.11 — December 2026

- **Describe: a folder is one line.** One figure and a thin bar for Proxies, one for Descriptions, so a folder at 4% and one nearly full are told apart at a glance.
- **One mark for what needs a look** (⚠ and how many things), beside the button. No mark means nothing is wrong. A problem is never hidden, only its explanation.
- **Click a row and it opens** with everything that was written on it before: previews and files that play as they are, what could not be made and why, what is not made yet, when the folder was checked on the disk. Click again and it closes.
- **"✓ done" only when nothing is left.** A folder that is finished but has failures shows the mark, not "done".

## 0.15.10 — November 2026

- **Describe: a row has one button**, the one it needs now (Start now, Try again, Start on this one now). Everything else a folder can do is in its menu (⋯): Move up, Move down, Remake proxies, Describe again, Export descriptions, Take off the list. Nothing was removed.
- **Describe: finished folders fold into one line** ("12 folders done: show"). A folder that still needs something is never folded away.
- **Describe: "described with an older version" is said once** for the page, with one button that describes those files again in every folder that has them. It was a sentence on every row.
- **Describe: a folder shows its name**, with where it is under it, in place of the whole path in bold.
- **Describe: the two tests are under Advanced.**
- **Copying starts with From and To.** The kind of copy chosen is explained under them; the three kinds are one click away ("The three things this page does").
- **Editors' projects: one line** over the relink button; the full explanation is behind its ⓘ.

## 0.15.9 — November 2026

- **Search: Open folder.** A third button in the large view and in Properties, and in the right-click menu. It shows the folder that file is in, here in Search, as Finder would: its files as the usual tiles, each with Add to pull, and its folders to click into, each with how many files it holds. A line on top shows where you are as steps to click, so you go up to the event and across to its other folders. **Back to …** returns to your search, on the page you were on. The tabs, Sort and Filters work inside a folder; typing in the search box looks everywhere again. No "add all": a folder is for looking and picking.
- **Add to pull has its own row** in the large view and Properties; Copy path and Open folder sit under it.
- **The server tests run again.** Since the helper's doors were closed to other machines (November), `tests/test_server.php` stopped at the first such door and ended as a pass with nothing checked. It now runs as the machine Rushes is on (119 checks), and a test that stops early fails.

## 0.15.8 — November 2026

- **Overview is lighter.** A drive's card shows its name, how full it is, how much is playable and described, and the one thing that needs you. The rest shows under the card when the pointer is on it, and is always on the drive's page. A click opens the drive.
- **A card has no buttons any more.** Remove from Rushes, Make this the archive… and Keep playable and described are on the drive's page, where the first and the last already were. Nothing was removed.
- **"Also on this Mac" is one line** naming the drives; it opens to the same rows and buttons as before.
- **The helper's switches are one line** that says which are off ("Switches · Off: Check copies") and opens to the same switches.
- **A drive's Health lists only what needs you**: a number, a sentence, one button. What is fine is one line at the end. Duplicates and Tidy up are no longer rows there: they are the tabs on top.
- **The three levels say their figure**; the explanation of each is behind its ⓘ.

## 0.15.7 — November 2026

- **Manage's side menu is shorter.** Overview, the drives, then Copying, Describe, Editors' projects and Setup. Tidy up, File in (Reorganize), Rescue, Duplicates and Cache are no longer in it: each works on one drive, so each is on that drive (its page, the tabs on top, a right click on the drive), exactly where it already was. Nothing was removed and no name changed. While you are in one of them, its drive is lit in the menu.
- **Activity no longer takes a fifth of every page.** It is a strip on the right edge with a dot while something is running. A click opens it over the page; its » button, a click outside or Esc closes it. In a narrow window it is in the side menu.
- **Describe has its own icon**: an eye in a viewfinder.
- **Copy path gives a path that exists** when the archive is a folder inside a share. For an archive at `/Volumes/Studio Share/Footage` it gave `/Volumes/Footage/…`, without the share's name; the Windows path had the same fault. A wrong path saved in a browser by an earlier version is replaced by itself.

## 0.15.6 — November 2026

- **Search: the kind of file is a row of tabs** under the search box (Everything, Videos, Images, Audio, Project files), each with how many were found, in place of the menu inside the box. Same in the Viewer and the Premiere panel.
- **Search: one list.** The pages no longer explain themselves ("pages 1–8: found by what they show…"). Where the videos found by what they show end, one line says "Also found by name", once. What is found, and its order, did not change.
- **Search: one place to look at a result.** While the large view is open, Properties steps aside and stops playing; it is back when the large view closes.
- **The parts list names libmbfl** (LGPL-2.1+), the library inside PHP's mbstring. It was inside the app since PHP was first shipped and on no list; its license text now goes in the LICENSES folder, and CREDITS.md says what the license asks.

## 0.15.5 — November 2026

- **FFmpeg and PHP are compiled from their own source, in the open.** A new public repository, github.com/x0on/rushes-parts, holds the recipes; GitHub compiles them and publishes each program with its fingerprint, its license texts and the list of what went in. Nobody stands between the source and the program any more, and a security release is one changed version number.
- **PHP 8.5.13** (was 8.5.8, five security releases behind): php.net's source, checked against the fingerprint php.net publishes, with only what Rushes' pages use. About thirty built-in libraries become four (SQLite, zlib, libzip, and what PHP's own source carries), none of them LGPL. The app's parts list goes from 45 parts to 20.
- **FFmpeg 9.1 without any GPL part** (LGPL), from ffmpeg.org's source, used only if FFmpeg's own release key signed it. Proxies are made on the Mac's video chip as before; when it cannot be used, OpenH264 does it in software (before: x264).
- **The build checks PHP's fingerprint** before it goes into the app, as it does xxHash's.
- **The parts list names Rushes' own license** once `LICENSE.md` is in the repository.

## 0.15.4 — November 2026

- **The Viewer: Download this preview.** In the large view, and in the right-click menu of a video: it opens the video and says how to take a copy, beside the player. A page opened from a folder is not allowed to save a file itself (the browser plays it instead), so the browser's own player does it: right-click the video → **Save video as…**, or **⋮** → **Download**. What is saved is the preview, an MP4 any computer opens. A picture says *right-click → Save image as…*; a video with no preview says to ask an editor for it, with a pull.

## 0.15.3 — November 2026

- **Copies are proven with XXH3-128 again, and get their ASC MHL record.** The part that computes it (xxHash) was not in the app: it went missing from the build's folder between 3 October and 9 November, the build said nothing, and the app fell back to another fingerprint (BLAKE2) and said nothing either. Every copy made meanwhile was verified as it was made, just as safely. What was lost: no ASC MHL record was written, and **Check copies** did nothing. xxHash is back inside the app.
- **It cannot go missing unseen again.** The build stops when xxHash, or any license text, is not there; it then opens the app it has built and looks for every part, and keeps that as a report beside the zip (`Rushes <version> build report.txt`). GitHub looks into every published release the same way (Actions → *what is inside the release*): a release lacking a part shows red, with the line that says which.
- **Check copies waits for you.** It could run at last, and on a large archive it reads for days (every older copy, against its original). The first time this version runs, it is switched off and Activity says so: turn it on in Overview when you want it to start, and off again whenever you like; it keeps its place.
- **Rushes says which fingerprint it uses.** Overview, beside the helper: *copies proven with XXH3-128 (ASC MHL)*. An app built without it says so in amber there, on the Check copies switch, and once in Activity.

## 0.15.2 — November 2026

- **Newer parts, for their security fixes.** The Python inside the app goes from 3.12.11 to 3.12.16. FFmpeg, where Rushes downloads it (Install the AI, or the first proxy on a Mac that has none), goes from 6.0 of 2023 to 9.1, now from Martin Riedl's builds, checked against his published fingerprint as before. PHP stays at 8.5.8: php.net is further on, but the ready-made builds Rushes uses stop there. It moves when Rushes builds PHP itself.
- **The describing tools at one version each.** Install the AI took whatever was newest that day, so two Macs could run different code and no list could say which. It installs the versions this archive describes with (mlx-vlm 0.7.2, mlx-whisper 0.4.3, scenedetect 0.7.1, huggingface_hub 1.32.0, and what they bring). A Mac already set up is left as it is.
- **A parts list with every release.** `Rushes <version>.cdx.json`: each part with its exact version, license, where it comes from and its fingerprint, in the format scanners read (CycloneDX). A test holds it to what the code really downloads and to CREDITS.md.
- **The license texts are inside the app** (`Contents/Resources/LICENSES`), a file for each part it carries. The build stops if one is missing.
- **Before a helper is paired, its doors take only the machine Rushes runs on.** They took anyone on the network until a helper was paired (security review, finding 4). On a Mac nothing changes: the helper is built in.

## 0.15.1 — November 2026

- **The Viewer's editors: a field for the name and a field for the address.** Setup asked for both on one line with a comma between, which nobody types that way: two addresses pasted in were refused, and nothing was saved. Each editor is a row now, name beside address, with an empty row to add one; emptying a row takes that editor out. What is missing is said by the editor's own name.
- **The pull's tick is a tick box.** A click on ✓ takes the clip out of the pull again (the file stays in the archive), on a picture, in the large view and in Properties; the right-click menu says **Remove from …** for clips already in it. Before, the only way out was the pull's own list.
- **From the security review of 25 November** (none could be reached without the Manage password):
  - *A line break in a job's folder could add lines to the job.* Someone signed in could have made the Mac's helper read an action Manage never offers. Such a folder is refused now, and the helper takes the first line that names a field, as the NAS always did.
  - *Tidy up could list a folder that a link led out of the archive.* It could be read (names, sizes), never changed. Reading stays inside now, as moving did.
  - *Hardening:* values a pull's page hands its script are escaped whatever they hold; every answer says what kind it is and asks the browser not to guess (`nosniff`). SECURITY.md says how the Mac app differs from a server: it answers only its own Mac unless you let other devices in, and then they sign in.

## 0.15.0 — November 2026

- **The Viewer: Search for the people who have no Rushes.** A page on the archive itself, **Rushes Viewer.html** at its top, opened by a double click from any computer that reaches the archive: nothing to install, nothing running, no questions, and it works with the Mac off. It is Rushes' own Search (the grid, the filters, the pages, a click to play, a double click for the large view), so what changes in Search changes there. It shows the videos and pictures inside the archive, as they were at the last daily copy of the catalogue, and says that date at its top. The Rushes app on a Mac writes it again each day, after an update, and when Setup changes. It answers as Rushes does: a test asks both the same questions and fails when one answer differs.
- **A pull made in the Viewer is sent to an editor as a request.** The pull is kept in that person's browser (the Viewer cannot write anywhere). **Send to an editor…** asks their name once, which editor, and what it is for, and opens an email with the request in it, between two lines of =====. The editors' names and addresses are typed in **Setup → The Viewer**, nowhere else.
- **Paste a request.** In Search, and in the Premiere panel: **Pulls → Paste a request…**, paste the whole email. Only the part between the two lines is read, so a greeting, a signature and a mail program's quote marks do no harm. It becomes a pull, "Request from …", to copy and import as any other. A clip that is no longer in the catalogue under that name is said to be missing, never guessed; a request with a part cut off makes nothing and says so.
- **A double click opens the video large from anywhere on its picture.** 0.14.5 opened it only from the picture's edges: a browser's player keeps a click on its middle to itself, so the second click was never heard. The player's controls now come half a second after the video starts.
- **No white ticks along the foot of a picture.** They marked where in a video the words were found, told nobody that, and drew the eye from the picture. The moments are still one click away: the large view and Properties show every shot.

## 0.14.5 — November 2026

- **A folder is asked for by its own name.** Previews for *Harbor Master's Office* were refused with "found no folder Harbor Masters Office": the name was stripped of its apostrophe on the way to the part that makes them, as it was of any mark outside a short list (# ! @ [ ] and more), so a folder that does not exist was looked for. Names are no longer altered; the same for one video's preview asked for from Search, which was refused outright for such a folder. (The NAS version still has the old rule.)
- **A double click opens the video large.** It always should have, over the grid, with ‹ › and the arrow keys to step, Esc or a click outside to close. Since a click began to play a video in its tile, the second click of the two landed on that player and was passed over, so nothing opened.
- **The page numbers stay at the foot of the results**, in Search in a browser as in Premiere, on a full page and on a short one, clear of the pull's bar.
- **The Premiere panel keeps up with Rushes.** Premiere keeps a panel alive for as long as it runs, so after an update the panel showed the old page until Premiere was quit. The panel now notices a newer Rushes within half a minute and loads itself again, saying so; never in the middle of a copy. **Reload**, in its bar, does it when asked.

## 0.14.4 — November 2026

In the Premiere panel (the page is Rushes' own, so updating Rushes is enough; the panel file need not be installed again):

- **No gap above the pull's bar.** The results stopped short of the bar and left an empty band between the page numbers and it. The results now run down to the bar, and the page numbers keep one place, at their foot, on a full page and on a short one.
- **Its menus are dark too.** The kind of file (Everything, Videos…) and **Copy to** opened as the Mac's own light menus; they are drawn in the panel's greys now.
- **Waiting is seen to be waiting.** Between pressing **Copy and import** and the first clip, while Rushes picks the copy up, the blue line moves instead of standing still.

## 0.14.3 — November 2026

- **The Premiere panel fills its panel.** In Premiere it stopped at a fixed height and left the rest empty; it takes the panel's whole height and width now, and follows when the panel is resized.
- **The panel shows Rushes as it is now.** After Rushes was updated the panel went on showing the page it had kept from before, the old one. It asks for the page afresh every time it opens, and Rushes tells it not to keep it.
- **A panel newer than Rushes says so.** With an older Rushes behind it the panel showed the ordinary Search page, light and with its top bar, and no reason; it now says that Rushes needs updating. The panel and Rushes go together: install *Rushes Premiere panel 0.14.3.ccx* and update Rushes to 0.14.3.

## 0.14.2 — November 2026

- **The Premiere panel is Search itself.** The panel no longer has a small search of its own: it shows Rushes' Search, the same grid, pictures, playing in the tile, filters, pages and Pulls menu, dressed as a Premiere panel (its greys, its blue, its small type) and without what an editor does not need there (the top bar, Ingest, Manage). It fits the panel at any size, docked narrow or a whole second screen.
- **The project's pull, along the bottom.** The pull being filled is the open project's own, named after it and made when first needed; the pull button on a picture adds to it, **Clips** lists what is in it (× takes one out), and the Pulls menu fills another pull instead. **Copy to** picks the drive; **Copy and import** copies the pull there (*Rushes pulls / the pull's name*) and brings the copies into the project, saying how it goes on the same line. A clip is imported once: pressed again, only what was added since is imported.
- A panel that cannot reach Premiere says so, and still gathers and copies. Install the new *Rushes Premiere panel 0.14.2.ccx* over the old one.
- Search in a browser is as it was.

## 0.14.1 — November 2026

- **Rushes inside Premiere.** A panel for Premiere (25.6 or newer; *Window → UXP Plugins → Rushes*): search the archive there, and **Import** on a clip copies it to the drive chosen (the copy of 0.14.0), then brings the copy into the open project. A clip asked for this way goes into a pull named after the Premiere project, so a project's footage is in one folder, *Rushes pulls / the project's name*, and Rushes remembers what the project took. **Import** on a pull does the same for all of it. It says how the copy goes and what was imported, and nothing is imported from a copy that failed. It comes as its own file, *Rushes Premiere panel 0.14.1.ccx*: double-click it and Creative Cloud installs it. The Mac version: it talks to the Rushes app on the same Mac.
- A copy's record now tells where each clip went (what the panel imports).

## 0.14.0 — November 2026

- **Copy the clips to work on.** A pull has a fourth step: pick a drive this Mac sees (or its Desktop) and press Copy. The clips themselves are copied beside each other into *Rushes pulls / the pull's name*, to edit from a faster drive than the archive. Copies only: the originals are read and stay where they are, and the copies are yours to delete when the job is done. It says how it goes (which clip, how much, a bar) and can be stopped; pressed again, it carries on and passes by what is already there. Two clips of one name (two shoots' `DJI_0003.MOV`) are both kept, the second saying its folder. Only where the Rushes app runs on a Mac, asked for on that Mac or signed in to Manage.

Everything from 0.13.59 and 0.13.60 (neither published on its own) comes with it: Search plays in the grid, numbered pages, Properties when asked for, renders of one piece shown once, one video playing at a time, and a drive kept playable and described from its own card.

## 0.13.60 — November 2026

Search, as it is used: the pictures have the page, and a video plays where it is.

- **A click plays the video in its tile**, from the moment that was found, with the player's own controls. One at a time: the one before stops and its picture comes back. With ⌘ or Shift a click only picks (several, for a pull). Double-click still opens it large.
- **Properties, when asked for.** The panel beside (the description, the shots of the video, its versions, the file) is shut until it is asked for: right-click → Properties, or the **i** on a tile. Open, it follows what is picked; its × shuts it. The pictures have the whole width the rest of the time. Right-click also has Play here.
- **Pages.** Everything found is on numbered pages of 120: first the videos found by what they show, then what was found by its name alone, which says so. A result is on one page only. "Show 120 more" and "show 200 more" are gone, and with them the page that grew and grew.
- **One grid.** "Files" under the videos was the videos (and pictures) found by name and not by what they show; shown as a second, unexplained grid of blank tiles. They are pages of the same results now, and a video with nothing to show says why: *no preview yet*, or *not described yet*.
- **Renders of one piece are shown once.** Promo 001, 002, 003, FINAL, 001_480 and one saved under a music track's name were seven tiles with one picture: their names do not say "version" the way Rushes reads names. Made pieces beside each other in one folder, of exactly the same length, are one tile now, with how many there are; the one named final stands for them. Camera footage is never folded.

## 0.13.59 — November 2026

The first step back to drives: a drive is looked after from its own card, not from a list of folders.

- **Keep playable and described: one switch on each drive.** On Overview, on the drive's card, and on the drive's page. On, every folder of the drive that has videos goes on the list by itself (previews, then descriptions, one folder at a time), a folder made later too. Off until someone turns it on: a whole drive can be days of the Mac's work, so it asks twice and says how many videos are left. Videos and their sound, as describing has been since 0.13.45; still images are not part of it.
- **On the drive's page, each folder says where it stands and what can be done.** *Do this first* for a folder on the list; *Leave out* for one the switch should pass by (*Put back* undoes it); *Make previews and descriptions* for one that is not on the list, as before.
- **Health counts previews too.** How many videos could not be made (*See why*), and how many are not made yet in folders whose run is over (*Try again*, which makes only those).
- **Footage waiting to be filed is passed by.** A server copied in and not yet put on the shelf is often a second copy of what the shelf has; the switch takes it once Tidy up has filed it. By hand it can go on the list any time.
- **Describe is as it was.** Nothing was taken away: the list, its order and its buttons work as before, and show what the switch added.

**Search: one video plays at a time.**

- **Pause pauses.** The picture in the panel starts the video with a click, and went on listening for clicks after it had: a click on Pause started it again from the top.
- **No more videos playing unseen.** A player that was replaced (another clip picked, a shot clicked, Pause pressed) was taken off the page without being stopped. It played on: its sound went on, and it kept writing its own shots into the description of whatever was shown, so several at once gave sound over sound and a description that flickered between videos until the page was reloaded. A player is stopped and emptied before it leaves the page, and a click on a shot moves the one player there is.

## 0.13.58 — November 2026

- **Choose folder… is back on Describe.** 0.13.54 took the button away with the Mac's own folder window (which read a whole folder over the network before the page heard anything). The button was never the fault. It opens a list inside the page now, from Search's catalogue: click into a folder, press Choose. It opens at once and never reads the share. Typing still works, and the buttons for folders not on the list sit above the box, where the box's own suggestions cannot cover them.
- **A share that drops while previews are made is waited for.** The runner used to walk on down the list, counting every file it could not reach as failed, a second each, and then call the folder done: one folder showed "done" with 189 of 5,195 videos playing. It waits up to 15 minutes for the archive to come back and carries on; if it stays away, the run stops and says why, and Try again carries on from there. No file is called failed for it.
- **A folder is not called done while videos are still to be made.** Its row says how many are not made yet, and Try again makes only those.
- **One count of what could not be made.** The page listed files the runner had stopped trying (code files, Premiere's renders, empty files): 100 on one line, 35 on another. The page uses the runner's rule now.
- **Every check runs by itself.** `sh tests/all.sh` runs all of them; GitHub runs it on every push, and the build makes no app from a commit that did not pass. `PROMISES.md` lists what Rushes always or never does, each with the check that holds it to it. Search (every result reachable, no cache files, single-word suggestions) had no check of its own until now.

## 0.13.57 — November 2026

- **Previews and describing pass by what is not footage.** Premiere's preview renders, cache folders, and the packages of a code project (whose `.d.mts` files only share a camera's extension) were given previews and descriptions, or tried and failed, at every run. They are left alone now, and not counted among a folder's videos. The same rule as the *cache* label.
- **A broken file is tried once.** An export that never finished or a copy that was cut off cannot be read by anything; its preview was tried again at every run. It is tried once, still listed under "could not", and tried again only when the file changes. What failed for another reason (the share away, no room) is still tried every run.
- **Empty files are not videos.** A "video" of a few bytes (an empty recording, a saved error page) is passed by.
- **A preview is never bigger than its original.** A very wide graphic (1287 x 51) made 720 high came out 18,000 wide, which no encoder takes. Small clips keep their size.

## 0.13.56 — November 2026

- **The words offered under "Narrow it:" are single words.** A theme like "parks & recreation" was offered whole, and a click added the "&" to the search as if it were a word: almost nothing matched. It offers *parks* and *recreation* now, each on its own.

## 0.13.55 — November 2026

- **Search answers in about a second or two, not half a minute.** On a large catalogue (885,000 files, 300,000 described shots) a search took 25 to 80 seconds: whether each video found was a cache file was asked with a list that was made again for every one of them, up to 120 times a search. It is asked per file by its path now; the camera and reel are looked up once, not joined to every file; the counts read the catalogue in its own order; and the page lets go of the search before when a new one starts. The same answers as before, with no change to the database.
- **Every video found by what it shows can be reached.** The page showed the best 120 and counted only those ("119 videos" when thousands showed it). Now it says how many there are in all, and **show 120 more videos** brings the next page until all are there. Footage filters with no words stopped at 2,000 videos, and a search that found more described videos than the database takes names for (999 on an older one) failed: both are gone.
- **Narrow it:** above the videos, the tags and themes they have most are offered as chips. A click adds the word to the search; taking it out of the box widens it again.
- **Cache files are never part of Search.** The filter that could show an editing app's preview renders and peak files is gone; Manage → Cache is where they are looked at.
- **A file sent in is never run.** A file uploaded from a phone (or delivered by an editor's Watcher) with a name ending in `.php` could be opened by its address, and ran as code on the Mac. Everything in the inbox is refused now, and PHP runs only where Rushes' own pages are.

## 0.13.54 — November 2026

- **Choose folder… is gone; the folder box offers the archive's folders instead.** Picking a folder in the Mac's window made the browser read every file inside it over the network before the page heard anything: a big folder (22,000 videos) never arrived, so the button seemed to do nothing. Now the box offers the archive's folders as you type (and those of drives kept where they are), each with how many videos it holds and whether it is on the list already, and under it the departments not on the list yet are buttons: one click fills the box. From Search, so it is instant; nothing is walked over the share.

## 0.13.53 — November 2026

- **Describing picks up again in minutes, not half an hour.** Each time describing restarted part-way through a big folder (an update, Pause, a test, the share dropping), it listed the whole folder over the share, loaded the AI, then read 8 MB of every file it had already described to recognise it: for a folder like 12,000 files, about 70 GB over the network before any new work, while the page said "loading the model". Now this Mac remembers each file it has recognised (its name, size and time, in a list kept on this Mac only), so a restart walks past them without reading them; a file that changed is read again. The AI loads only when a file actually needs describing.
- **Each step is said.** The describing row and the top bar say "listing the folder: 8,500 files so far …", then "checking the files already described" with the count, instead of "loading the model" the whole time.
- **The describing test no longer counts loading the AI as describing time** (its first clip read slow).

## 0.13.52 — November 2026

Fixes from a review of 0.13.50–0.13.51, done by a second reader who had not written the code.

- **The composition pass no longer loads the AI when there is nothing to do.** It looked for waiting files only after loading the model (several GB), so an idle Mac loaded it every hour to find nothing, and the top bar said "Composition · loading the model" each time. It now looks first.
- **The composition pass and the tests really stop within seconds.** The helper only checked for Pause, a folder to describe or 7 am when the AI printed a line, which on a long take could be minutes, or the whole model load. It now checks every 2 seconds whatever the AI is doing. The tests stop on Pause too, and after 2 hours at most.
- **A shot whose composition failed is tried again**, on a later pass, up to 3 times, instead of being marked done with none (an error, or the Mac short of graphics memory).
- **A describing test that crashes says so under its own button**, not under Measure fingerprints; it never fails with "division by zero" when no clip could be read; and it never makes a folder where the archive mounts when the archive has dropped.
- **Activity counts the composition truly**: only files given it (not ones skipped or left to retry), including the one finished just before a stop.
- **A folder's kept preview count lasts an hour from when the zero first appeared** (it could be minutes), and the share is asked again every 10 minutes rather than every minute while it misbehaves.

## 0.13.51 — November 2026

- **The composition is a pass of its own, after describing.** 0.13.50's test showed that the composition (a second AI question for every pile, about 4 seconds each) was nearly half of describing's time, while reading pictures from the originals costs almost nothing (0.4 s). Describing now writes what is in each shot and leaves the composition for later: about 40% faster, so footage is findable sooner. Whenever there is nothing to describe, the helper adds the composition to every file waiting for it, from the still kept beside each pile (the same picture the description came from; the video is not opened again). Findable first, judged after. It shows in the top bar ("Composition · 3 of 12 files") and on the Describe card, Activity keeps how many it did, and it stops at once for a folder to describe, Pause, 7 am in night mode, or a test; each file is written whole, so a stop loses nothing.

## 0.13.50 — November 2026

- **Compare ways of describing (a test)**, in Manage → Describe. Since piles, the AI is no longer most of a file's time, so this measures what is: about 10 clips already described, short ones and long takes, described three ways with every step timed — as now (pictures from the original, plus the composition, a second AI call per pile), with pictures from the 720p preview, and from the preview with a shorter answer. The descriptions go side by side in `_rushes/tests` on the archive, to judge the quality by eye before anything changes. About 30 to 60 minutes; describing steps aside and carries on after. Nothing described is changed.
- **A folder's previews are not lost to a half-answering share.** The share can answer for a folder while its files do not (this happened just after the Mac woke): every finished folder read "0 previews" for a few minutes. A folder that had previews and suddenly counts none now keeps its last count, for up to an hour; previews really removed are said after that.

## 0.13.49 — November 2026

- **A folder's previews are not counted while the archive is away.** When the share stopped answering during a count, every preview read as missing and a folder's row said "0 previews" (and "245 of 2,184 play") until the next count; nothing was lost. Now the last count stands until the archive answers again.
- **Speech is said as off.** Writing down what is said has been off on purpose (searching what is said is kept apart from what is seen), but Describe still said the AI "writes down what is said" and showed "0 lines of speech". It now says speech is off until it is turned on (settings `analysis.speech`).
- **Files described with an older version** say what Describe again does now: one description per stretch that looks alike (piles), with the composition.

## 0.13.48 — November 2026

- **Describing by piles (description version 5).** A video is looked at every 5 seconds; each look becomes a fingerprint on the graphics chip (about 66 a second on this Mac); looks that look alike in a row make a pile, and the AI writes one description per pile, from its clearest look at full quality. A 2-hour meeting at one table is 1,440 looks in about 20 seconds and a handful of descriptions, where it was 1,440 descriptions (5 to 12 hours of AI). It replaces the shot detector, moments inside long takes and joining unchanged moments, so shaky night footage is no longer cut into 1-second "shots" each described. Each pile keeps its fingerprint for searching by look later. If the fingerprint model cannot be had, describing goes on the older way and says why. Files described before stay as they are, said as an older version; Describe again redoes them only when asked. To describe the older way on purpose: settings `analysis.piles: false`.
- **Counts read right:** a folder's row never says "70 of 40 files described" (images described before 0.13.45 counted on one side only); it says the number described.
- **The top bar counts folders really waiting:** it said "20 folders with previews ready" from old lines of folders already described.
- **Nothing silent:** the fingerprint test says "installing …" and "loading the model …" as it does them, and the once-a-day copy of descriptions from the archive says how far it has got.

Changes the helper's code (`analyze.py`, `ingest.py`): signed again.

## 0.13.47 — November 2026

- **The fingerprint test runs.** On the first real Mac it failed with "the model could not be downloaded from huggingface.co", which was wrong twice over: the site was reachable, and the real error was a missing piece (protobuf). The test checked only for PyTorch and transformers, and transformers is already installed for describing, so it never installed protobuf and sentencepiece. It now checks each piece on its own and installs what is missing; and it blames the network only for a network error, saying any other error as it is.

Changes the helper's code (`analyze.py`): signed again.

## 0.13.46 — November 2026

- **Measure fingerprints (a test)**, on the Describe card. Before describing changes to "fingerprint every frame, pile what looks alike, write one sentence per pile", this measures it on this Mac: how fast its graphics chip turns stills into fingerprints, and how many piles the long takes already described fall into (up to 500 stills). Describing steps aside for it and carries on after; nothing is changed. The first time it installs PyTorch (about 300 MB) and downloads the model (about 800 MB, SigLIP, Apache 2.0); a blocked download is said as such. The result stays in Activity.

Changes the helper's code (`analyze.py`, `ingest.py`): signed again.

## 0.13.45 — November 2026

- **Describing leaves still images out: video and sound only.** Photos, graphics and the frames of renders (a lens-flare render exported as hundreds of JPGs slipped past 0.13.44, which only grouped PNG, TIFF, DPX and EXR sequences) took hours of the AI for black frames and flares. A folder's count of files to describe leaves them out too, so it never says images are "not described yet". Image descriptions made before stay searchable.
- **The Rushes app's Overview says everything that is happening.** "Doing now" only looked at copying, so it said "Waiting · nothing queued" in the middle of describing. It now lists what the menu and the pages' top bar list ("Describing · Parks & Recreation · 8,192 of 20,891").

Changes the helper's code (`analyze.py`): signed again.

## 0.13.44 — November 2026

- **An image sequence is described once, as one clip.** A render written one PNG per frame ("Titles_05475.png" …) was described frame by frame: thousands of AI questions for one animation, and thousands of entries in Search. Now frames with the same name and a running number in one folder (PNG, TIFF, DPX or EXR; at least 24; never camera photos) are one clip: described from its first, middle and last frames, tagged "image sequence", found once in Search. The frames already described one by one leave Search when their sequence is described (the next time its folder is described; nothing is deleted).
- **Transparent images are no longer black squares.** A render of titles or silhouettes with a transparent background is shown to the AI on grey, so what is in it can be seen.

Changes the helper's code (`analyze.py`): signed again.

## 0.13.43 — November 2026

- **A long take is no longer described again and again when nothing changes.** A locked-off camera on a street corner was described every 5 seconds, so one picture ("a yellow convertible parked on a residential street…") came twelve times, each taking the AI 13 to 30 seconds. Now a moment whose still is the same as the last one described (under 15% of the frame changed) is joined to it ("1:55 → 2:15"), and only the moments where something happens (people walking in, the camera moving) are described. Faster describing, and Search shows the picture once. Descriptions made before keep their repeated moments.

Changes the helper's code (`analyze.py`): signed again.

## 0.13.42 — October 2026

- **Only at night stops at 7 am, even in the middle of a folder.** It was only looked at between folders, so turning it on during a 40,000-file folder changed nothing for days, while the page said "Describing waits for 10 pm, and stops at 7 am". Now 7 am stops it like Pause (every file finished is kept) and it carries on at 10 pm.
- **The top bar no longer says "Describing" when describing is off.** Switched off on Overview, it said "Describing · 20 folders with previews ready · starts beside any copying", which nothing was going to do. It now says "Describing is off · 20 folders waiting · switch Describe footage on, in Overview", or "Describing waits for the night · starts at 10 pm".
- The share the archive is on is said once in the technical log ("VIDEOS is on the share smb://…"), so it can be checked that a drop will be connected again.

Changes the helper's code (`ingest.py`): signed again.

## 0.13.41 — October 2026

- **A share that drops is connected again by itself.** When the archive's share drops (the Mac asleep, the network, the server), Rushes asks macOS to connect it again, every minute for ten minutes and then every five, with the password saved in the Keychain; Rushes never sees it. Each try is in the log and on the Rushes app's Overview ("connecting it again by itself: tried 3 times since 23:57"), and Activity says when it is back. A drop at midnight now costs a minute, not the night. Quit Rushes to keep a share disconnected on purpose.
- **A disconnected archive's folders are not "gone".** With the archive's share dropped, every folder of it on the Describe list said "not here any more … Take it off the list". They now say "VIDEOS is not connected" and wait (Connect again, on the Rushes app's Overview); nothing on the list changes, and Rushes does not go looking for where they "moved". "Not here any more" is only for a folder that is really missing from a connected archive.

## 0.13.39 — October 2026

- **The descriptions are kept on this Mac too, and describing no longer needs the archive to be there.** Describing writes to the Mac's own copy, then copies to the archive's `_rushes/analysis` whenever it is connected (after each folder, and every 10 minutes when idle); once a day anything newer on the archive comes back. Newest wins both ways, and nothing is ever deleted on either side. A share that drops at midnight no longer stops a night of describing, Search keeps showing stills while the archive is away, and the AI's work has a second copy. The first time, the archive's descriptions (a few GB) are copied to the Mac before anything is described, with its progress on the folder's row; it needs 20 GB free and says so if there is not. A helper on another computer keeps writing straight to the archive.

Changes the helper's code (`ingest.py`): signed again.

## 0.13.38 — October 2026

Found by testing on the real Mac (20 stills on an external drive, with the archive share dropping):

- **Describing says why it waits.** With the archive away, the descriptions have nowhere to go: describing now waits, says so on the folder's row and in the top bar ("VIDEO is not connected, and the descriptions are kept on it"), and carries on by itself when it is back. It used to start, fail at once, and say "loading the model" for half an hour. A run that stops with an error says the error on its row, and is tried again 5 minutes later instead of in a loop.
- **Connect again**, on the Rushes app's Overview, when the archive's share has dropped: macOS opens it again with the password in its Keychain (or asks in its own window). Rushes never sees the password. Rushes does not disconnect shares; macOS does not reconnect them by itself.
- **Photos are counted.** A folder of photos said "0 videos · 0 GB" and "describing · 0 of 0"; it says "20 photos or sound files", and no count while the model loads.
- **Export descriptions includes files Search has not listed yet** (a folder just added): it found 0 clips in a folder of 20 described stills.
- **Start on this one now** no longer says "its previews start" for a folder described without previews.
- **No Dutch angle from the model's horizon.** On a third run of the stills it drew a tilted line along a cart path on a level frame. It comes back measured from the pixels.

Changes the helper's code (`analyze.py`, `ingest.py`): signed again.

## 0.13.37 — October 2026

- **Composition is only what is measured.** The model is no longer asked what it "sees" (silhouette, symmetry, leading lines, a low angle…): in two runs on the same 20 stills it said silhouette on 12 and leading lines on 11, and changed its answers from one run to the next. Search, a shot's Details and Export descriptions keep only the tags worked out from the marks (thirds, golden, centred, horizon, diagonals, space, negative space, fill the frame). Silhouette and symmetry can come back later, measured from the pixels.

Changes the helper's code (`analyze.py`): signed again.

## 0.13.36 — October 2026

Composition, after a test on 20 real stills (13 of 20 found the right subject; four kinds of wrong tag):

- **No Dutch angle from a short line.** A tilted horizon says Dutch angle only when it runs across at least half the frame; a table edge or a stage corner did it.
- **A centred subject is neither rule of space nor short-sided.** Those tags need the room ahead and behind to differ by more than 5% of the width (a 1% difference said short-sided).
- **"Frame within a frame" and "layering" are no longer asked.** The model said them on nearly every frame, so they found nothing.
- **The subject's name is the model's own.** The question showed "a few words" as an example, and the model sometimes answered with exactly that; it is no longer shown, and that answer is left empty.

Changes the helper's code (`analyze.py`): signed again.

## 0.13.35 — October 2026

- **Composition, in Describe.** Every shot now also says how it is framed. The vision model is asked a second, separate question per shot: where the main subject is, the eyes, which way it faces, the horizon and strong lines, and what is clearly there that a measure cannot find (a frame within a frame, symmetry, a silhouette, a low angle…). It only marks where things are; the composition tags are worked out from those marks by geometry, the same rules as the Composition Lens page: rule of thirds, on a thirds intersection, golden rectangle, centred, horizon on a third or centred, level horizon or Dutch angle, the 45° method, golden triangle, dynamic symmetry, ascending or descending diagonal, rule of space or short-sided, negative space, fill the frame. Each tag keeps which mark fell on which guide and how far, so it can be checked. Searchable ("rule of thirds", "silhouette"), shown in a shot's Details, and in Export descriptions. Describing takes longer (one more question per shot).
- **Describe again adds the composition** to folders already described, from the stills already saved: the video is not read again and the descriptions are kept. Nothing is redone by itself; a described folder says how many files are of an older version.

Changes the helper's code (`analyze.py`): signed again.

## 0.13.34 — October 2026

- **Moments inside long takes.** A shot longer than 8 seconds (a speech, a dance floor, a ceremony in one take) was one description, however long: a 3½-minute take had one. Now it is also looked at about every 5 seconds, each moment its own entry with its start and end, said as part of its take (`take`, `moment`, `of` in its description). Describing a long take takes longer.
- **Describe again**, on a described folder's row: describes again only the files described with an older version (before moments inside long takes), in its place on the list. Rushes never re-describes by itself when describing improves; a folder described before says so on its row. Asks twice.
- **Part of day after midnight is night.** A clip from midnight to 5 am was "afternoon" (the camera's clock was read right; the rule was wrong). Put right in every description already made the next time its folder is asked for, with nothing described again.
- The describing line says "from the originals" for a folder without previews (it said "from these proxies").

Changes the helper's code (`analyze.py`, `ingest.py`): signed again.

## 0.13.33 — October 2026

- **What is in a folder is read on the disk itself, the moment it is used**, and that reading is what the Describe list shows: its videos and size, "checked on the disk 4:43 PM". It was counted from Search's list, which a drive just added has not finished: a folder of one 51 GB clip showed "0 videos". A folder is read when it is added to the list, and, while it is still being worked on, again when Describe is opened and its last reading is more than half an hour old (one folder at a time). The reading runs in the background and says how far it has got ("checking the folder on the disk… 1,200 files so far"); one that stops moving for 10 minutes is said, and starts again by itself. Nothing is changed: it only reads.
- **What changed since the reading before is said**, on the row: "2 files missing · 1 new since the reading of 4:43 PM — see which", with the names.

## 0.13.32 — October 2026

- **The time left for previews is honest.** It was the gigabytes left divided by the average speed of earlier folders, mostly 1080p, where reading is the limit; 4K is limited by encoding and went about three times slower than it said ("about 13 minutes" took over 30). Now, while a folder is being made, its time left comes from its own pace, once 3 files and a minute are behind it ("working out the time left" until then). A folder not started yet shows "perhaps …, a guess from earlier folders", said as a guess.
- **Describe without previews**, on a Describe row not described yet: for footage that only needs describing. No previews are made (previews being made for it stop; the ones finished are used), and describing takes it in its turn from the originals: slower to describe, and it does not play in Search. **Make previews too** undoes it.

## 0.13.31 — October 2026

- **Start on this one now**, on each Describe row not finished. It goes to the top of the list. Proxies being made for another folder stop (every one finished is kept) and carry on by themselves once this one's are made; then describing steps aside for it between two files, and goes back to where it was after, keeping every file already described. Changes the helper's code (`ingest.py`): signed again.
- **Choose folder…** (was Choose in Finder…) **finds a folder of a drive added to Rushes even before Search has listed it**, on the drive itself (folders only, at most 8 deep, in seconds): a drive just added waits behind the archive's listing, and its folder was "not in the archive".

## 0.13.30 — October 2026

- **Choose in Finder (Manage → Describe) finds a folder of a drive kept where it is**, not only of the archive: it looked only in the archive, so a drive's folder was "not in the archive". If the drive is not added yet, it says to add it first.
- **Search it where it is is now called Add to Rushes** (Drives, for a drive Rushes sees and does nothing with): kept where it is, nothing on it copied, moved or changed, as its question says.

## 0.13.29 — October 2026

- **Make previews and descriptions from a folder's right-click** (Tidy up's Finder columns), on the archive or a drive kept in place: only that folder, or each folder picked, goes on the Describe list, and nothing else of the drive. The results go where they go for any drive: previews on the archive, never on the drive itself.
- **Export descriptions**, from a folder's right-click and on each Describe row: one JSON file of every clip under the folder (folders inside it too), with its path exactly as the Mac sees it, its duration and its frame rate as an exact fraction (`60000/1001`), and every shot's start and end in seconds (the exact values: frame = seconds × rate), with timecode beside them for reading, from the clip's own starting timecode and marked drop-frame or not, and its description, tags, themes and text on screen. Lines of speech too, when there are any. A clip not described yet is in the file, marked so. While it runs it says "N of M clips"; then a save window where the browser has one, else Downloads. Nothing is written on the drive.

## 0.13.28 — October 2026

- **Try again on a folder whose files are not all described** (Manage → Describe), on its row, in place of "add the folder again". It keeps the folder's place in the list and does only what is missing: proxies not made, files not described.
- **A file whose speech failed is no longer counted as "could not be described"** when its pictures are described. It counts as described, and the folder says "speech failed on N" (its speech alone is tried next time). A folder of 951 files, every one described, showed "365 of 951" and "586 could not be described": the old helper code, with speech on, failed to transcribe them again on every try. Changes the helper's code (`analyze.py`, `ingest.py`): signed again.

## 0.13.27 — October 2026

- **Another website can no longer use Rushes through the Mac's own browser.** A request from the Mac itself needs no password, and a website could point its own name at the Mac (DNS rebinding) to have its pages press Rushes buttons there. Rushes on a Mac now takes requests from the Mac itself only when they are addressed to `127.0.0.1` or `localhost`, as Rushes always opens itself. Other devices are unchanged: they still sign in.
- **Guessing the password is stopped after 10 tries.** After 10 wrong passwords in a row, from any device and any door, Rushes takes no password for 15 minutes. The Mac Rushes runs on is never locked out, and its own wrong tries (a script there with an old password) are not counted. New passwords are at least 8 characters; one already set keeps working.
- The upload's running fingerprint is read back only as a fingerprint (`unserialize` takes no other kind of object).

## 0.13.26 — October 2026

- **The helper's own code is signed again, so the Mac takes it.** Rushes installs the helper's code (copying, describing) only when it carries the Rushes signature, and it had not been signed again since 0.12.11: every change to it since then (the one log, describing a kept drive's previews, speech off) stayed out, and the helper went on with the code of early October. Signed now for this version; the check that would have caught it (tests/test_menu.py) is in the list run before every build.

## 0.13.25 — October 2026

- **A file you Remove leaves "Could not be made" at once.** The list came from the folder's saved count, up to ten minutes old (or older): three files moved into Recently Removed were still listed, and Show in Finder said they were not there. What could not be made is now read as it is, every time.

## 0.13.24 — October 2026

- **A file that will not play can be moved out of the way from where it is listed.** Each file under "Could not be made" has **Remove** beside Show in Finder (it goes into Recently Removed; Tidy up's right-click says Remove too): look at it, and if it does not play, move it aside. It is Tidy up's own Remove: its folders kept, Undo right there, and nothing is deleted until Delete All. It leaves the list at once.

## 0.13.23 — October 2026

- **Describing looks at the pictures only, as decided: speech is off.** Writing down what is said (Whisper) had been left on, listening to every clip. It is parked until "what is said" becomes its own kind of search; describing is faster without it. It can be turned on in the settings (`analysis.speech`); what was already transcribed is kept.

## 0.13.22 — October 2026

- **Each folder's row counts what is there, not what the last run did.** Proxies: *"✓ 40 of 40 play · 33 previews · 7 as they are"* (a video already light enough plays as it is, and needs none), instead of "25 made". Descriptions: *"70 of 71 files described"* (videos, photos and sound), and how many are not yet, instead of "70 files".

## 0.13.21 — October 2026

- **Previews of files ffmpeg has much to say about are made.** ffmpeg's words went into a pipe read only when it finished; a file it says thousands of lines about (a 4K Panasonic clip that plays perfectly in QuickTime) filled the pipe, and ffmpeg stopped, waiting for it to be read: the preview grew by nothing (once for a whole day). Its words now go to a file.
- **A media engine that makes nothing is followed by software**, not by giving up: after 3 minutes of nothing on the chip, the same file is made in software, and the log says so. Checked on the clip that stopped (P1300126.MOV, 4K Panasonic): read whole at 275 MB/s, and made in software from its start, middle and end.
- **"Could not be made" no longer says a file is damaged** when it is not known: it says whether the file reads fine, and ffmpeg's own last words. Files listed there before: **Try again** makes them.

## 0.13.20 — October 2026

- **What is happening names the file it is on**, in Activity, the top bar's list and everywhere it is said: *"Making previews · Building Department · 2 of 197 · 1 could not · now: P1300126.MOV"*, *"Describing · … · now: <file>"*.
- **A file that made nothing says which it is:** its bytes are read once more (start, middle, end). They come: *"the file itself is damaged"*. They do not: *"the disk did not give its data: a bad patch, or the share"*. And each file on the "could not be made" list has **Show in Finder**, to look at it where it is.
- **Every file a preview could not be made for is said by name** in the proxies' log (the page's "What the archive machine said last"), with why.
- **The folder 0.13.18 took by name is no longer described.** Putting the list back left the helper's own line for that folder (a cache, no videos) in its queue, so it went on "describing" it; that line is taken out.

## 0.13.19 — October 2026

- **A moved folder is found from the moves, never from its name.** 0.13.18 looked for a folder moved earlier by its name, and took a folder of the same name that was only a cache's copy of a drive's folder names (no videos in it). Now Rushes follows the folder's own files through the moves it wrote down (Tidy up and File in write every one, in `_rushes/origin`), however many times they moved, and the folder is where they are now. If no move says where it went, its row says so, with the folders of that name only as hints. The folders 0.13.18 took by name, now holding no videos, go back and are looked for again this way.
- **A file whose reading is stuck no longer holds up the previews.** A proxy that grows by nothing for 15 minutes (the file damaged, or the disk or share not answering for it) is given up, said with why, and the next file is made. ffmpeg's report of a file is waited on for at most 5 minutes, and never for ever, even if ffmpeg itself cannot end. One such file held the Building Department at 1 of 197 for a day.

## 0.13.18 — October 2026

- **The Describe list follows folders you move.** Search, previews and descriptions already followed every move made in Tidy up or File in; the list of folders to describe did not, so a folder filed after it was put on the list was looked for where it used to be, and said "queued, starts next" for ever. Now every move takes the list with it: the folder keeps its place on the list, its previews' count and its turn with the helper, and Activity says so. Folders moved before this are found again when Describe opens, where Search has their files, if one folder of that name exists; if there are several, none is guessed: the row says "not here any more" and names them.

## 0.13.17 — October 2026

- **One file can no longer stop the previews.** Over a weekend the Building Department's previews started every three minutes, listed 540 to make, and stopped before the first, for two days: one file broke the build (most likely metadata written in another encoding, which cameras and Windows do), the build ended, and started again on the same file. Now each file is guarded: one that breaks anything is said in the proxies' log (*could not make …: why*), counted as failed and skipped, and the next is made. A file whose report does not come within 5 minutes is skipped the same way. File names in other encodings are kept as they are. If a build ever stops for another reason, the proxies' own log says why, where the page shows it.

## 0.13.16 — October 2026

- **One answer to "is anything happening?", everywhere.** Rushes works in four lanes at once: its own jobs, previews (proxies), describing, and the helper's copying and checking. Each surface used to ask some of them, so the top bar said "nothing running" while previews were being made. Now one list holds every lane, and the top bar, Overview, the Activity column, a drive's Health and the menu bar all read it: *"Making previews · Human Resources · 1 of 25 · and 1 more"*. Click the top bar's line for the whole list, each with its progress and the page it belongs to. Something asked and waiting its turn says so ("starts within a minute"). "Nothing running" is said only when every lane is idle.

## 0.13.15 — October 2026

- **Make previews and descriptions works on any folder name.** A folder with an apostrophe (*Harbor Master's Office*), a # or brackets was refused, and the refusal was said at the top of the page, out of sight: the link seemed to do nothing. Now any folder of the archive goes on the list (never one outside it), and if one is ever refused, it says why right under the link.

## 0.13.14 — October 2026

- **A job cut short by a restart no longer says "running" for ever.** Installing an update restarts Rushes; a job running then (Look for broken files, at 75,000 files) stopped, but the top bar went on saying it ran, Stop did nothing and Look for broken files stayed greyed out. Now Rushes notices when it starts again, says in Activity that the job did not finish, and the button works again.
- **A job waiting for the helper says so.** Heavy reading (Look for broken files, Find duplicates, Delete All's comparing) waits while the helper copies or checks copies on the disk. The top bar now says "paused while the helper uses the disk, it carries on by itself" instead of a number that stands still.

## 0.13.13 — October 2026

- **Tidy up's sizes, as in Finder.** Drag the line after a column to make it wider or narrower (double-click the line to fit the longest name), drag a window's bottom edge to make the windows taller, and drag the line between two windows to give one more room (double-click: half and half). Rushes remembers them.

## 0.13.12 — October 2026

- **No numbers beside the drives in the left column**, open or folded: the counts are on the drive's page and its bar. Folded, the column shows no numbers at all, only a red dot where something needs you.

## 0.13.11 — October 2026

- **Rushes is built around the drives.** The left column lists them under **Drives**, the archive first. A click opens the drive's page: its three levels, a new **Health** box (broken files, files waiting to be filed, editing cache, Recently Removed, duplicates, Tidy up, and what is running on it, with Stop), each with its count and the button that opens it. A right click on a drive, in the column or on Overview's cards, offers everything that can be done to it as a menu.
- **The drive's bar.** Everything opened for a drive (Tidy up, File in, Rescue, Duplicates, Cache, Back up or Copy) has the drive's name and those same choices as tabs on top, with counts (*Rescue 606*). Tidy up opened from a drive starts there. A drive's page has an address of its own, so a reload, the back button or a link comes back to it.
- **The side panels fold away.** The left column folds to its icons (« or ⌘\), still showing counts; Activity folds to a strip (»). Rushes remembers how you left them.

## 0.13.10 — October 2026

- **Rescue no longer calls a sidecar or a camera's file name sure by its name and size.** Sony cards reuse names like `C0051M01.XML` on every card, and sidecars are nearly all one size, so 0.13.9 could fill a broken April sidecar from a February one. Now a sidecar is sure only from where it was copied from, or from a folder of the same name; names a camera gives (`C0051M01`, `FX30.0944`, `A069C942_…`, `DJI_0128`, `IMG_6583`) are never sure by name and size alone; and a card's own folders (`CLIP`, `PRIVATE`, `CAM 2`) do not count as "a folder of the same name". Look again after updating.
- **Rescue says what it is doing, where you clicked.** The ticked files stay ticked and each says *waiting*, *rescuing now*, *✓ rescued* or *✗ could not* (and why). A strip above the groups says "Asked ✓ 66 files: waiting for Rushes to start it (it looks for new work every minute)", then "Rescuing 14 of 66" with a bar, then how it ended. Rescued lately is short: the file, and the folder its good copy came from.
- **Stop, in the top bar, on every page** for a job that stops between files (Rescue, Look for broken files, Delete All): it finishes the file it is on and stops; the rest stay as they were. What is running in the top bar opens its page.
- **The working spinner shows on every page.** It was defined page by page, and Rescue, Tidy up and the Activity column had none: "working" showed as nothing moving.

## 0.13.9 — October 2026

- **Rescue is three groups of folders, not one long list.** Tiles at the top: **Ready to rescue**, **Check first** (a file of the same name only) and **No copy found**; one is open at a time. Inside, the files are in folders that fold, as in Reorganize; a chain of folders that each hold one folder is one line. A folder's box ticks everything in it. Each row is short (the name, *empty* / *damaged* / *too small*, where the good copy is); hover it for the whole path.
- **Remove, from Rescue.** **Remove…** on a folder (or a right click) moves the whole folder to Recently Removed, choosing which folder on the line. In No copy found, **Remove** moves the ticked files. It is Tidy up's own Remove: Undo brings it back, and nothing is deleted until Delete All. What was removed leaves the list at once.
- **The files on a server over SSH are read with the simplest commands** (`dd`, `wc`), which a NAS has: its copies were never offered before, because the NAS's `od` did not take the options a Mac's does, and nothing said so. Now how many were read is said, on the page and in Activity, whenever it is not all of them.
- **Fewer false alarms:** a small file that starts the way its kind must is a real one (a 49 KB sound effect); an `.mts` that is plain text is code (TypeScript), not a clip; `node_modules` folders are not looked in.
- The top bar says "Looking for broken files · the archive · 355,000 files so far", not the job's name twice.

## 0.13.8 — October 2026

- **A server over SSH says what it is doing.** Asked, it says "asked: it starts within a minute" (and after what, if another job runs first); a listing that stops for any reason says why, on the page; "No route to host" says what to check (macOS's Local Network permission for Rushes, or the cable).
- **A folder that is a shortcut works** (a QNAP's /share/VIDEO points to /share/CACHEDEV1_DATA/VIDEO): it is followed, as Terminal does.

## 0.13.7 — October 2026

- **Rescue looks on a server over SSH too** (Rescue → Also look on a server over SSH), for a NAS Finder cannot open but SSH can. Give it a name, the address as you type it after `ssh`, and its folder (such as `/share/VIDEO`). Rushes uses this Mac's own SSH login, the one Terminal uses: it never asks for or keeps a password. It lists the server's files once (names and sizes only, light on its disks), and **Look for broken files** then looks there for good copies too, reading only the first bytes of the candidates, with the same "sure" rules. **Rescue** copies only what you tick from it, one file at a time, and swaps it in only when the fingerprint taken on the server and the one taken here agree. Nothing on the server is ever changed.

## 0.13.6 — October 2026

- **Rescue only calls a copy good when more than its name says so.** Cameras number their clips the same on every card (Clip0004, DJI_0004, C0153), so a file of the same name elsewhere may be another shoot: 0.13.5 offered *2020/AUGUST/Clip0004.MXF* as the good copy of *2021/CASA LINDA/Clip0004.MXF*. Now a copy is **sure** only when it is where the file was copied from, or the one in a folder of the same name, or a name no camera gives with every copy the same size. Anything else is shown as **same name only** with a warning, and is never ticked for you; **Tick all sure ones** ticks only the sure. Look again after updating: the list from before does not know which are sure.
- **Rescue's buttons are above the list too**, not only at its end.

## 0.13.5 — October 2026

- **Rescue** (Manage → Rescue): broken copies in the archive found, and good ones brought back. **Look for broken files** reads the first bytes of every clip and sidecar in the archive: an empty clip, one too small to be a clip, or one with another file's data inside (a 1 KB "MP4", an XML holding a video, as a damaged disk or a broken copy leaves them) is broken. For each it says where it came from (the copy records), grouped by source, and the good copy Rushes can see: its source, or a file of the same name elsewhere in Search, on the archive or a drive, that is not broken itself; or that there is none anywhere. Looking changes nothing. **Rescue** replaces only what you tick: the good copy is copied in and read back byte for byte, the broken one goes to Recently Removed, and every swap is written down.

- **A folder's properties are counted on the drive itself.** They were counted from Search, which had not seen folders moved in Finder since it last looked: a folder full of footage said "0 files". Now Tidy up's info column counts what is really there (for a very big folder, "at least" what it counted in a few seconds), and says when Search is behind ("1,240 of these are not in Search yet"), with where to fix it.
- **Empty folder** says so, instead of "0 · Zero bytes".
- **Empty files, told apart:** clips with zero bytes (broken: a copy that never got its data) are counted apart from other empty files (often a card's or a program's markers, harmless), and **Show where** lists them, clips first.
- Moving or removing a folder Search has not seen still writes down every file in it (read on the drive), so relinking and Delete All know them.

## 0.13.4 — October 2026

- **A page never runs an older Rushes.** After an update, a page that was already open could still be the old one and ask for things the new Rushes no longer does ("unknown op" in Tidy up). Now every page notices within seconds that Rushes was updated and reloads itself; if something is being done on it at that moment, the top bar says "Rushes was updated · Reload" instead.

## 0.13.3 — October 2026

- **Removing is one step, as in Finder.** Right-click → Move to Recently Removed, ⌘⌫ or Delete moves it there at once, no question: nothing is gone until Delete All.
- **Recently Removed is a place in Tidy up.** Pick it in a window's list to see what was removed, as it was; drag anything back onto a folder of the archive to recover it. Dropping onto a Recently Removed window removes, as dragging to the Trash. Undo works both ways.

## 0.13.2 — October 2026

- **Properties, in Tidy up.** Pick a file or a folder and its details show in a last column, dates first. A clip shows **Shot on**, the date the camera wrote inside it, which survives every copy (Finder's Created is usually just the day it was copied); then Modified and Created, its size, length, picture, codec, camera and timecode. A folder shows how many files and how much, how many are empty, its clips' dates from oldest to newest, and the year Rushes would file it under, with why.
- **Move to Recently Removed**, as Finder's Trash: right-click, ⌘⌫ or Delete. It says first how many files and how much, and how many exist nowhere else Rushes can see. Undo brings them back; the space comes back only with Delete All. An empty folder is simply removed.
- **Zero bytes says so**, in red, instead of a size rounded up.
- **Tidy up in the side bar**, under Reorganize. File in, Tidy up and File in as a list are tabs, each with an ⓘ instead of a long paragraph; **Add a window** instead of Another window.

## 0.13.1 — October 2026

- **Tidy up works like Finder.** Finder's column view, in two windows side by side (add more with **Another window**), each on the archive or a drive in Search. Click to open folders, ⌘-click and ⇧-click to select several, and drag onto a folder to move them there, at once. Right-click for Rename, New folder and Show in Finder; Space plays a clip that has a preview.
- **Better than Finder where it counts:** a move inside the archive is a rename (nothing copied), Search follows at once, previews move with their clips, every file's move is written down so Premiere projects can be relinked, and **Undo** puts the last changes back. A folder of the same name asks before merging; a merge never puts a file over another, and can be undone too.
- A drive kept where it is can be looked at side by side with the archive; nothing on it changes here. Nothing changes here while a tidy-up is moving files, and Rushes' own folders (`_rushes`, PROXIES) are never moved, moved into or named. One change at a time, whoever asks.

## 0.13.0 — October 2026

Rushes around its drives: one log, what is running shown first, and previews for any drive, kept on the archive. (0.12.52 and 0.12.53 were built and never released; they are this.)

- **Previews for a drive kept where it is.** Its page now has **Make previews and descriptions**, for the whole drive or any folder, as the archive's has. The previews are kept **on the archive** (in Rushes' records, under the drive's own ID), never written on the drive. They play in Search even when the drive is unplugged, with a badge: "Preview · the original is on …, not plugged in". Then the helper describes them, as it does the archive's. A folder waits on the Describe list while its drive is unplugged. (The Rushes app on a Mac; a server setup comes later.)

## 0.12.52 — October 2026

- **One log.** Rushes' jobs and the helper's work (copies, tidy-ups, describing) now write into one technical log, in the order they happened; the helper's lines say `helper ·`. Manage → Activity and the Rushes app show the same log. (A helper on another computer keeps its own.)
- **What is running comes first on Overview,** with its bar: a tidy-up or a copy at the top, not halfway down. "Nothing running" is only said when nothing is: it no longer shows while a tidy-up moves files.
- **No more In Search box:** each drive's card already says its files and size.
- **The archive's card says "being filed now"** while a tidy-up runs (its waiting count updates when the move ends and Search reads the drive again).
- **The foot of the side bar names the archive and how full it is,** instead of one total of files across drives that hold the same footage.

## 0.12.51 — October 2026

- **The technical log is live during a tidy-up or a copy.** Each step runs in its own process, which held its lines back and wrote them in chunks: a tidy-up showed only its first line for many minutes. Now every line appears as it is written.

- **A tidy-up shows progress from its first file.** The helper read the size of every file in the plan before moving the first one: on a network share, hundreds of thousands of looks, minutes with "0 / 0" and nothing else. Now each file's size is read as it is moved, the first line of progress comes at once, and the top bar says "getting ready" while the records are read.
- **The review reads as a summary, not an error:** "Ready to move · 319,296 files (43.1 TB) from 175 folders, into VIDEOS", the years in one sentence, and the examples folded under "Examples: where one file from each of a few folders will go".

## 0.12.49 — October 2026

- **Show in Finder.** On the Mac Rushes runs on, a placed folder in File in, and any folder in Tidy up, opens in a Finder window: look at its clips (space bar plays them), then decide. Nothing in it is touched. From another computer the button stays **Show it**, which opens the left side down to the folder.

## 0.12.48 — October 2026

- **Tidy up: changes inside the structure, without Finder.** Reorganize has a second tab, **Tidy up**: your structure as a folder tree. On any folder, **Move to…** another folder (as a folder inside it, or merged into it), **Rename**, or make a **New folder**. Every change is planned first and shown (struck through, with where it goes, and in a list), and nothing moves until **Apply**: the same review, the same one-file-at-a-time move, recorded for Put back and for relinking Premiere projects. A department's own folder is not moved here, and nothing goes inside itself.
- Reorganize's tabs are now **File in** (what you have been doing), **Tidy up**, and **File in, as a list**.
- The name box of a folder kept as a folder is saved as you type, and its row says where it goes at once (before, only after Enter).

## 0.12.47 — October 2026

- **Name the folder it goes in as.** A folder kept as a folder (DRONE, COUNCIL EVENTS) now has its name in a box you can change. Give two folders the same name and they become one: DRONE and 009 DRONE FOOTAGE both named **DRONE** land in one `Public Affairs Department / DRONE`.
- **A collection keeps its years inside it.** A kept folder with folders in it files each of them by its own year, inside it: `Public Affairs Department / DRONE / 2016 / City Hall` and `… / DRONE / 2026 / City Hall`, so the same place over the years stays apart. A folder with only files in it is one shoot, under its year.
- **A guessed folder keeps its name.** Only a folder whose name is nothing but the department's (PARKS, POLICE DEPARTMNET, Public Affairs, PLANIN & ZONNING) gives up its name. "Central Park" or "Bulding Web" no longer lose theirs: they go in as folders, under their year.
- Files loose in a department's old folder go under that folder's year (a year in its path, or their dates), not straight into the department.

## 0.12.46 — October 2026

- **Footage per drive, not one big number.** The Rushes window lists each drive Rushes looks after, with what it does with it (the archive, in Search), its files, its size and what is free, instead of "files in the archive" and a total that added up drives holding the same footage (an old server copied into the archive counted twice). Overview's **In Search** tile does the same: how many drives, and each one's files and size.
- **One way of counting a terabyte, everywhere: Finder's** (1 TB = 1,000,000,000,000 bytes). The window and the web pages counted it differently, so the same footage showed as 73.84 TB on one and 81.19 TB on the other.

## 0.12.45 — October 2026

- **Move to… no longer jumps or flashes.** Placing a folder now changes only what changed: its row leaves the left side, the folders above it count again, and only its department is drawn again. Nothing else is redrawn.
- **Your place is kept for real.** 0.12.44 kept the window's scroll, but Manage scrolls inside its own column, so the page still jumped to the top; now every part that scrolls stays where it was.

## 0.12.44 — October 2026

- **Reorganize keeps your place.** Placing a folder redraws both sides in place: the page and each side stay scrolled where they were, instead of jumping as if the page had reloaded.
- **A dragged folder is never opened as a link.** A folder dropped anywhere but a department or the left side does nothing; the browser no longer gets the chance to take it for something to open.

## 0.12.43 — October 2026

- **Move… says what it is doing.** Working out where every file goes (reading each folder's clip dates for its year) can take minutes on a big archive: it now says so as it goes, "Reading clip dates to find each folder's year: 120 of 316 folders · 45 s", instead of a still button.
- **What you approve is exactly what moves.** The plan is worked out once, for the review; **Yes** queues that same plan instead of working it out again (faster, and nothing can change in between).
- After **Yes**, it says how the move runs: one file at a time, never over another file, progress in the top bar, and it carries on where it stopped if paused.

## 0.12.42 — October 2026

- **Being under a department is the yes.** Rushes places every folder that matches a department, so there are no "Yes, here" buttons any more: you **Take out** what does not belong (it goes back to the left, and stays there). Names that are only similar are marked **guess: check it**, and each department's heading says how many there are to check.
- **No "keep its name" on a department's own folder** (BUILDING DEPARTMENT into Building Department): its name always goes, so nothing is doubled. A folder you drop that is not a department's keeps its name as a folder, with a switch to change it. Each row says where it will go.
- **Show it** works for placed folders too: it opens the left side down to it.

## 0.12.41 — October 2026

- **Reorganize reads as two folder trees.** On the right, each department is a heading with a folder icon, and what goes into it sits indented under it, with a guide line down the side: placed folders first, then **Suggested** (dimmed, with a question mark). Empty departments are one quiet line; a department folds and opens. The left side is the same tree, each level indented under its folder.
- **Clearer names for the two sides:** **Where it is now** (what is not organized yet) and **Where it will go** (the new structure, before anything moves).

## 0.12.40 — October 2026

- **Every suggestion shows its whole path**, the way Finder would: the drive it came on, then each folder, the one that would move in bold (`old server › Departments › **Building**`). **Show it** opens the left side down to that folder and points at it.
- **Suggestions with the same name are one line:** "Building · 2 places · 28 files", with **Yes, all** or one by one. Folders with no video in them (permit records, documents) are not suggested; ones with fewer than 20 files wait behind "and 1 small one".
- **The left side shrinks as you go:** a folder placed leaves it, the folders above it count only what is still to place ("3 of 31 files left"), and the top says how many files are still to place.

## 0.12.39 — October 2026

- **Reorganize by drag and drop.** Two panes: on the left what waits to be filed, as folders that open like Finder's; on the right your departments. Drag any folder, however deep, onto a department (or use **Move to…**); drag it back, or press ×, to take it off. **Move** first shows how many files go, into how many year folders, with an example from each folder, and asks again. Nothing moves before that, every move is written down, and Put back puts it all back.
- **Rushes suggests, you decide.** A folder named exactly as a department is placed for you. One that only looks like one (PARKS, POLICE DEPARTMNET) is a suggestion, found however deep, waiting for **Yes, here**.
- **A department's old folder gives up its name:** what is in PARKS goes into Parks & Recreation, each folder by its year. Any other folder keeps its name under the year; **keep its name** switches between the two.
- What you placed is kept in your browser until it is moved. **List** is still there, as the second view.

## 0.12.38 — October 2026

- **The archive itself as the shelf** (Setup: "VIDEOS itself: departments straight at the top"): a folder at the top that is not a department ("VIDEO from QNAP") is a whole drive copied in. Reorganize files its folders under the department without the drive's name, as it does on a named shelf, and the archive's card counts it as waiting (it said every file was waiting, or none).

## 0.12.37 — October 2026

Rushes organised around drives: each drive is asked what it is, and the archive is changed in one place.

- **Make this the archive**, on a drive's card in Overview. It asks what the old archive becomes (a drive still read in Search, where the archive is backed up, or nothing), asks twice, and then every part of Rushes switches at once: the pages, the helper, and the Mac app. The new archive is listed straight away. Nothing on either drive is moved, copied or deleted.
- **No more "the archive" on the wrong drive.** A drive that used to be the archive was still called the archive (it keeps Rushes' records folder). Now only the archive Setup names is.
- **Setup and the Mac app show the archive** and say where to change it, instead of each having its own picker. Changing it no longer goes back through the setup steps.
- **Each drive is asked on its own:** a drive Rushes does nothing with yet offers **Search it where it is**, **Copy into the archive…** or **Make it the archive…**. Setup 03 shows and changes each drive's answer; Setup 01 is only the default.
- **Departments A to Z everywhere:** Ingest, Reorganize, the drive pages and Setup. Setup's list is tighter, and says it only links each department to a folder already there; Reorganize files what is inside.
- **One Turn Rushes on:** when Rushes is stopped, its window shows the button once, not twice.

## 0.12.36 — October 2026

- **Quit quits.** Quit from the menu bar now closes the Rushes window too. Left open, it kept the app "in use", and a new version could not replace it.
- **Stopped says so, with the switch.** When Rushes is stopped (after Quit, or Work → Run in the background off), its window says "Rushes is stopped: nothing runs", with a **Turn Rushes on** button right there, also in place of "Open Rushes". No more connection errors under it, and no "Starting Rushes …" while nothing is starting.

## 0.12.35 — October 2026

- **Overview said "The archive is not answering" when it was.** One drive or file name that is not valid UTF-8 (written by an old Windows machine, say) made the whole status answer empty, and the Mac app's switches went grey. Such a name is now shown with a replacement character instead, and everything else carries on. The drive pages, Reorganize, Activity and Duplicates answer the same way.

## 0.12.34 — October 2026

Tidy up for an archive that is a big shared drive: whole drives copied onto the shelf, a year for every folder that has evidence of one, and folders left alone. Tidy up still shows everything first, moves only what you pick, writes every move down, and can put it all back.

- **Whole drives on the shelf are filed from there.** With the shelf named (VIDEOS, say), its own folders that are not a department ("VIDEO from QNAP", "VIDEO from the old server") wait to be filed. Their folders go under the department without the drive's name, and two drives with the same folder fill one folder, file by file; nothing is ever put over a file.
- **Department, then year, then the folder, whole.** The year comes from a year in the folder's path, or else from its clips' own dates: the oldest believable date each clip carries (the camera's, or its modified date; never the "created" date a copy resets). When the clips disagree, there is no year: the folder goes straight under its department rather than into a wrong one. Each row says its year and why.
- **Folders left as they are** (Setup → Archive structure): a photo library, say. In Search, never offered for filing, not counted as waiting.
- The archive's card and page count what waits inside the shelf too.

## 0.12.33 — October 2026

The first step of Rushes organised around drives. Nothing here copies, moves or deletes anything new.

- **Each drive card has three levels:** Searchable (its files are found by name), Playable (the share of its videos that play in Search) and Described (the share the AI described). They are counted from Search, so an unplugged drive still shows where it was.
- **A card opens the drive's own page:** the three levels with what moves each one on, its folders with their own progress (a folder opens to its folders), and what can be done on it: Find duplicates, Clear editing cache, Back up / Copy this drive, Remove from Rushes, and its own Recently Removed.
- **Previews and descriptions, folder by folder:** on the archive's page, each folder has **Make previews and descriptions**, which puts it on Describe's list. The list's order is the order they are made in.
- **Waiting to be filed:** the archive's card and page say how many files were copied in and are not on the shelf yet, with **Tidy up**.
- Previews for drives kept where they are come next: they need a place, asked per drive.

## 0.12.32 — October 2026

- **Overview, rethought around the drives.** From the top:
  - **What is happening, in one line:** "Listing the files · Studio Share · 29,500 files so far", or "Nothing running · last backup last night ✓".
  - **In Search:** how many files and how much, on how many drives. While a drive is being listed it says so, so a number that has not grown yet is explained.
  - **Drives in Rushes:** the archive, the drives in Search, the backup's and the copies', each with how much of Search is on it, how full it is and what it is for. **Remove from Rushes** takes one off the list; nothing on it is touched.
  - **Also on this Mac:** the drives Rushes sees and does nothing with, each with **Add to Rushes** (asked twice, with its size; its files are listed and found by name). When drives are copied into the archive, the button is **Copy into the archive…**, which opens Copying with that drive chosen.
  - **Worth a look:** only when there is something (cache to clear, a drive filling up, a copy that stopped), one line each, with its button.
- **Sizes that are right, or none.** A Mac gives Python wrong figures for a big network share (it said 27.61 TB free of 5.86 TB). Rushes now asks the way Finder does (df), every five minutes, and never waits on a share that does not answer. A size that cannot be right is not shown. The archive's own free space is read the same way.
- **What each drive is comes from the Mac itself:** a network share shows as one, whatever the helper reported.
- **Bars are grey,** amber from 80% full, red from 90%. Full is never green.
- **The free-space tile is gone:** free space is on each drive now. Cache and the other suggestions moved to Worth a look.

## 0.12.31 — October 2026

- **Overview shows the drives.** One card per drive and share the helper
  sees, with an icon for what it is (the archive, a network share, a drive
  plugged in, a card), how full it is, and what Rushes does with it: The
  archive, In Search, To copy from, Backup goes here, a copy going there, or
  "A card: Ingest". While a drive is being listed, its card says so, with
  how many files so far.
- **What is happening, in words.** The top bar, Activity and the column beside
  every page say "Listing the files · Studio Share · 48,210 files so far"
  instead of "reindex · 100%". That 100% was a number left over from an older
  job; each job's progress is now only its own. Every job has a plain name
  (Finding duplicates, Removing duplicate copies, Making proxies…), and
  Activity's full list starts with what is happening now. When a drive just
  plugged in or added has been listed, Activity says "Listed Studio Share:
  96,400 files, found in Search by name".
- **Setup says what happened when a drive is added:** "Studio Share added.
  Rushes is listing its files now…", or, when drives are copied into the
  archive (Setup 01), that it is a place to copy from and how to make its
  files searchable instead. Section 04 says that too, before anyone wonders.
- **Add a drive lists each drive once.** On a Mac the helper is part of
  Rushes, so its list and this machine's were the same drives twice, with the
  system disk among them.

## 0.12.30 — October 2026

- **Copy a drive onto another.** From any drive or share the helper sees, To
  another, into a folder there (`RAID 2 copy` by default), **once, now** or
  **every night**. The same careful copy as the backup: it only adds, never
  replaces or deletes, reads every file back, refuses the same disk, the drive
  itself and the archive. Not added to Search. Each pair gets its own box on
  Copying with its last good run, **Copy again now** and **Take off the list**.
  A drive that is unplugged makes only that copy wait.
- **Room, said before it starts:** when what is on From (or the archive, for
  the backup) is more than what is free on To, Copying says so in red.

## 0.12.29 — October 2026

- **Copy once in plain words.** Choose the drive, press **Continue**, tick
  the folders, press **Copy 12 folders · 3.4 TB**. The two lists are
  "Not copied yet" and "Already copied"; while the helper looks inside the
  drive it says "Looking inside RAID 2…". (It was "List its folders", "Still
  to come", "Copy the ticked ones".)
- **Space, said before it starts.** Beside Copy, the archive's free space;
  ticking more than that says so in red: it would stop part-way. A warning, not
  a block: what the archive already has is not copied again.
- **The archive shows its free space** in From and To, like every other drive.

## 0.12.28 — October 2026

- **Copy once: the drive is chosen right on Copying.** From lists every drive
  and network share the helper sees, with how much is on it, and the ones
  copied from before (marked when unplugged). Pressing Continue adds a
  new one as a source by itself, as Setup would: no detour to Setup. A card is
  shown greyed out ("a card: use Ingest"). Only a drive the helper reported is
  ever taken, never a typed path, a card or the archive itself.

## 0.12.27 — October 2026

- **Copying says what it is for, before anything is chosen.** Its box is now
  "Copy or back up", with one line for each: **Copy once** (a whole drive or
  server into the archive: From that drive, To the archive) and **Back up** (a
  second copy of the archive on another drive, every night or when asked: From
  the archive, To that drive; it only adds). When no other drive is plugged in,
  it says so: To only offers the archive until one is connected.

## 0.12.26 — October 2026

- **Duplicates in three kinds, three decisions.** Instead of one list of
  every copy with a row of folder chips: **Extra copies in the same folder**
  ("IMG_3241 2.HEIC" beside "IMG_3241.HEIC", a clip saved twice under two
  names), with a few examples and one Remove; **Copies in other folders of the
  same job**, job by job, each with Show and Remove; and **The same file in
  different jobs**, which is left alone: each job's project may point at its
  own copy, and removing one would make its media go offline. The files are
  folded until asked for (Show the files), and where two copies' paths differ
  is shown bright, the rest dimmed: `AUDIO/`**`MATERIAL/`**`Footsteps.wav`.
- **Duplicates no longer counts the system's own files or editing caches.**
  The hidden `._` files a Mac writes on drives like an exFAT T7 (each belongs
  to the file beside it, and they all look alike) and Premiere's audio
  previews (`.cfa`, alike across projects by design) were shown as hundreds of
  copies. The scan leaves them out; Cache looks after the caches.
- **Copying chooses From and To on the page.** A drive or server into the
  archive, folder by folder, once (what it did, now with List its folders
  right there); or **the archive onto another drive: the backup**, every night
  or only when asked. With nothing chosen, the page says what it is for instead
  of showing two empty boxes.
- **The backup** (Manage → Copying): the archive into a folder on another
  drive, keeping its layout, from 10 pm once the night's copies are done.
  It uses the same careful copy as everything else (read back and compared
  before a file gets its name), and it only adds: a file already there is
  checked, a *different* file with the same name is never replaced but
  reported, and nothing on the backup drive is ever deleted. Recently Removed
  and Rushes' own records are not backed up, and the drive must really be
  mounted (an empty folder left where it was is the system disk). It refuses a folder on the same disk as the archive (that
  is not a second copy) or inside it. Not in Search, and its records are kept
  apart from where footage came from. Overview has a **Backed up** tile: when
  the last good run was, red when a nightly one is two days late; "What runs
  by itself" lists it too.
- **An ⓘ near the right edge opens to the left** (and one near the bottom
  opens upwards), so its explanation is never cut off under the Activity
  column.

## 0.12.25 — October 2026

- **Setup is a tree, not a wall of settings.** Each section is one line,
  closed, with how it stands: a green ✓ when it is done, amber when something
  waits on it. The first thing still to do opens by itself, marked
  **Start here**. Opening one section closes the others; Archive structure's
  four parts fold the same way inside it. Each section has its own **Save** and
  folds back when saved, and the next one to do opens. Tools (password, the
  exports, Jobs and tools) sit at the end, folded too.
- **Reorganize has the Activity column** like Copying, Duplicates and Cache:
  every move shows as it happens. (Setup and Activity itself have none.)
- **Reorganize's list folds by top folder:** one line per folder with one
  "Goes to" for all of it, opened only when its folders need to go different
  ways. A drive with 217 folders becomes a few dozen decisions.
- **No more ".no-shelf-chosen":** before the shelf is chosen, Setup and
  Reorganize say "the folder you choose" instead of an internal placeholder,
  and "Folders not in the plan" says to choose the folder first.

## 0.12.24 — October 2026

- **Manage's menu, grouped by what each page does.** Overview first: the
  dashboard. **Transfer**: Copying (was Transfers), Reorganize, Duplicates
  and Cache, the pages that move files (each shows everything first, asks
  first, records every move and can put it back). **Footage**: Describe and
  Editors' projects. **System**: Activity and Setup.
- **Every on/off switch is on Overview only.** Copying no longer repeats the
  helper's box. Describe says whether describing is on or paused, with a link
  to its switch; "Only at night" stays in Describe.
- **The default-password warning shows on Overview only**, where its button
  is; Setup has the form itself.

## 0.12.23 — October 2026

- **Setup holds the archive's structure.** What the top folders are, which
  folder they live in, who can add one, the list, and how a shoot's folder is
  named moved from Reorganize to **Setup → Archive structure**. Its line says
  "Not set yet: Ingest waits for this" until the shelf is chosen. Each part
  still saves on its own, and saving still moves nothing.
- **Reorganize is only the tidy-up**: moving older folders into that
  structure. "No department in its path" is said once above the list, with a
  small tag on each such row; long example names are shortened in the middle
  (the whole name shows on hover).
- **Edit projects after a tidy-up** moved to **Editors' projects**.
- **Jobs and tools moved into Setup**, folded at the end, with the admin
  password and Take everything with you. Old links land there.
- **The menu is shorter**: no "Back to search" (the top bar has Search) and
  no Jobs and tools. Every item has its own icon.
- **Activity is shown once**: on the Activity page the short feed beside it
  is hidden.
- **Dark scroll bars in the dark theme.** The pages now tell the browser they
  are dark, so scroll bars, dropdown lists and the date picker match.
- **Pages use the window's width.** Boxes grow with it; paragraphs of
  explanation stay a readable width.

## 0.12.22 — October 2026

- **Forgot the password? Set a new one at this Mac.** The sign-in page, opened
  on the Mac that runs Rushes, offers "Forgot it? Set a new one"; being at
  this Mac is enough. Other devices are signed out when it changes, and
  Activity records it. The menu bar's Other devices page has the same row.
- **Search finds whole words, plurals and related words.** "old" no longer
  matches "holding"; "elder" also finds old person, abuelo, anciano; "kid"
  finds child, niño. About 37 English/Spanish groups, in rules.json.
- **Keywords are what the video is about** (tags and themes). Text seen on
  screen moves to Details.
- **The side panel:** the name sits on top, with larger labeled buttons
  (Add to pull, Copy path) under it; the big view shows its name in its bar.
  One scroll bar per column, not two.
- **Sounds play right on their row**, with a play button and a progress
  line, and only one plays at a time. An MP3 and WAV of the same track show
  as one row.
- **The description follows the video** as it plays. "1 shot", not "1 shots".
  The chosen row stands out more.

## 0.12.21 — October 2026

- **Check for updates and Update in the menu bar work when the Rushes window
  is already open.** macOS only brings an open window to the front, so the
  request waited unread; the open window now looks for it every moment and
  answers at once.

## 0.12.20 — October 2026

- **Sounds play, pictures show:** an MP3, WAV, M4A, AAC, AIFF or FLAC plays
  in the panel, from the file itself; a JPG, PNG, GIF, WebP or HEIC shows as
  itself, on its tile and large in the panel. Nothing to make first; the
  original is only read.
- **Make its proxy now:** a video with no proxy says so in the panel, with a
  button that makes that one proxy on this Mac, in the background; it plays
  there as soon as it is ready. No need to add its whole folder in Describe.
- **Vertical video, done right:** a phone's 1080 × 1920 counts as HD, so a
  light one plays as it is; and proxies keep the short side at the chosen
  height (720 × 1280, not 405 × 720).
- **The details, folded:** in the panel and the big view, the name with Pull
  and Copy, then the versions, then the Description; everything else (the
  shot's tags, shot size, light …, the file's dimensions, codec, dates, copies,
  where it lives) is under **Details ›**, closed until clicked.
- **More room** around ‹ › ✕ in the big view, and **Pulls** in the header with
  its icon and a clear arrow.
- **Cache files left out of Search** (Capture One's previews, Premiere's
  renders …); Filters → Cache files shows them when wanted.
- **App backups are versions:** Audition's "Central Park_20250520T124759.sesx"
  backups and Premiere's auto-saves sit behind the real session or project,
  shown once with ⧉.
- **"DCI 4K"** names the cinema-width 4096 × 2160, instead of "1.9:1".

## 0.12.19 — October 2026

- **A calmer header:** the search field across the top with the kind of file
  inside it, and **Pulls ⌄** as plain text at its end. No boxed buttons.
- **A tool strip down the left edge** with **Filters**; a dot on it says filters
  are on. The Filters panel opens beside it, in sections that fold, with Clear:
  - **Sort by:** best match, newest, oldest, largest, longest, name.
  - **Show:** pictures or a list by folder, and the picture size.
  - **What it is, AI-generated** (include, only, leave out) and **Where**.
  - **Orientation, Resolution, Length** and **Year**, from each file's real
    size, length and folder.
  - **Shot size, People, Light** and **Mood**, from what the AI wrote about each
    shot: a video counts when one of its shots is all of them.
  Every filter that is on shows beside the count, with a ✕ to turn it off.
- **The length, not the match, on the picture:** the chip says how long the
  video is; a thin line along the bottom shows where in it the matches are.
- **Pull and Copy on the picture:** on the one under the mouse and the one
  picked, one click each, without opening anything; each says it happened.
  In the panel and the big view, Add to pull is filled with the accent colour
  and Copy is clearly outlined.
- **The list really is a list:** videos found by what they show are rows too
  ("at 0:03 of 0:30 · 3 moments").

## 0.12.18 — October 2026

- **A video is one container:** Search finds a video when your words appear
  anywhere in it, in any of its shots or in what is said, not only all in one
  shot. Each video shows once, by the shot that matches best, with where it is
  (0:16). The count says how many videos and how many moments.
- **Opening a video shows all of it:** every shot it has, in a strip, with the
  ones that matched your search marked; click a shot to see it, or to jump
  there while it plays.
- **The panel beside, rebuilt:** the name with two small buttons (Add to pull,
  Copy path), each confirming itself; the picture is the player (click it to
  play there, from that shot); the versions; the Description; the strip; then
  the shot's details and the file's, below.
- **The big view (double-click), with room:** the video large, its shots below
  it, and its keywords as buttons that search for them; beside it the facts at
  a glance (dimensions, type, codec, length, frame rate, size), the versions
  and the description. ‹ › go to the one before or after without closing.
- **A strict grid:** every picture the same size, square corners, columns that
  line up; a vertical clip sits on black instead of bending the grid. No more
  hover boxes over the pictures.
- **More versions joined:** 1080p, 4K, Broadcast/Delivery, YouTube, Instagram,
  Reels, Vertical and a second extension (".mov.mxf") count as the same video.
  Every version is still described on its own; only how they show is grouped.
  Each version in the list says its shape (16:9, 9:16 …, from its real size)
  and its language (ENG, SPA).
- **The shoot is the shoot:** a folder an edit is saved in (Output, Exports,
  Renders …) is no longer taken for the shoot's name.
- **Updates, said once and in front:** when a newer Rushes is ready, every page
  of the Rushes window says so at the top, with its Update button (the pill on
  Help is gone). "Updated to …" shows for a minute after an update, then goes.
  Check for updates in the menu bar opens the window and answers there.

## 0.12.17 — October 2026

- **Search is a wall of pictures:** what was found shows as stills in rows that
  fill the window, each at its own shape (a phone's vertical clip stays
  vertical). No words on them: a small chip says the kind, the length and the
  resolution, or where in the file a moment is. Files without a picture yet
  show their kind drawn; audio and project files are listed below. A list by
  folder is one click away (the two buttons at the right).
- **Versions show once:** "Promo", "Promo v2", "Promo_1", "Promo FINAL",
  "Promo ENG" and "Promo SPA" are one piece, shown by its newest version with a
  ⧉ and how many there are. Picking it lists every version beside it, newest
  first; one click shows that version. Only what is made here is joined (a
  camera's C0001 and C0002 stay apart), and only within the same folder or Output
  folder. Tried on the finished videos of a real archive: 1,002 files became
  354 pieces, none wrongly joined.
- **Filters, not a side column:** the kind of file (Everything, Videos,
  Images, Audio, Project files) is a menu in the search bar. Where to look and
  what a file is (Deliverables, Stock, AI-generated …) are in a Filters panel,
  hidden until **Filters** is pressed; they combine. Every filter that is on
  shows beside the count, with a ✕ to turn it off, and moments found in the
  footage obey them too.
- **Pulls** are a menu of their own at the top right; **recent searches** drop
  down under the search box.
- Nothing plays or loads until asked: a click picks, a double-click plays. The
  panel beside keeps its place while there are results, so a click never moves
  the pictures under the mouse.

## 0.12.16 — October 2026

- **Search, calmer and wider:** results use the whole window (and the panel's
  column when nothing is picked). A moment found in the footage is its picture
  with the time on it, one line of what it shows, and the file; tags, themes,
  light, mood and the rest are in the panel beside it.
- **Click picks, double-click plays:** one click picks a file or a moment and
  shows it beside; nothing opens. Double-click plays the proxy from the moment
  found, with **From the start**. Cmd/Ctrl-click picks more, Shift-click a run;
  "Add N to pull" then takes them all. A right click offers Play, Add to pull
  and Copy path. The "+ Pull" button on every row is gone; each action says
  it happened beside the count.
- **Files show their picture:** a described file's row shows its first still.
  Sidecars (.xmp, Capture One's settings) sit under their file ("+ 1 sidecar")
  instead of as rows of their own. Folder headings read as a trail, the shoot
  in bold, not as buttons.
- **Clearer words:** a file with no other copy says "1 — this file. No other
  copy on record."; shots count from 1; the count says how many moments were
  found when no file name matches, instead of "0 files".

## 0.12.15 — October 2026

- **Describe's AI card, simpler:** one main switch, Describing or Paused, with
  what it is doing now beside it ("Now: BIKE LANES · 12 of 73"); the schedule
  is a small switch below it, Only at night (10 pm to 7 am), off meaning any time.
  The separate buttons are gone.

## 0.12.14 — October 2026 (built, not released)

- **No copy of what is already light:** before making a proxy, Rushes reads the
  video. An MP4 or MOV in H.264, at most 1080p and 10 Mbit/s, with sound a
  browser plays (most AI-generated and stock downloads, web exports) gets no
  proxy: Search plays the original itself, the folder counts it as done, and
  describing reads it directly. Describe says how many were used as they are.

## 0.12.13 — October 2026

- **Proxies on a Mac:** Rushes on a Mac makes its own proxies now, for the
  folders on Describe's list (and Jobs and tools → Make proxies), on the Mac's
  media engine, at low priority, in software when a file needs it. Same records
  as on a NAS, so each folder's describing starts by itself once its proxies are
  made, and Search gets what the original is (size, frame rate, camera). Before,
  a folder said "Starting…" for ever. No ffmpeg on the Mac: the same pinned one
  Install the AI uses is downloaded once, checked against its fingerprint.
- Proxy quality says "the Mac's media engine" on a Mac; the clip test (the
  NAS's) is not offered there yet.

## 0.12.12 — October 2026

- **Search knows what each file is:** a new "What it is" list — Deliverables,
  the Stock library (stock footage, music, sound effects, templates, graphics),
  AI-generated, Graphics & animation, Camera footage, Photos, Design, Voice
  over, Recordings — wherever the files are. Rules only, from names, folders and
  sizes, tried on a real drive of every kind of media: anything in an Output
  folder is a deliverable; Envato's "…-utc" names and stock sites' names are
  stock (the file type says footage, music or a template); OpenArt is
  AI-generated; a video outside Output without a camera's name is a part made
  for the edit; a finished video reused in another project is recognised. Nothing
  is moved, so no project loses a link; macOS leftovers and LUTs are left out.
- **Describe, simpler:** the AI first (ready, or Install; Any time or Only at
  night; Pause), then the folders, then proxy quality folded away. The long
  explanations are behind ⓘ; Stop shows only while something runs.

## 0.12.11 — October 2026

- **Install the AI, with one button:** Manage → Describe installs what
  describing needs on the helper Mac (a Python of its own, ffmpeg, the tools,
  the vision and speech models; about 8 GB), each step turning and becoming a ✓.
  Every download is checked against its fingerprint; a step already done is
  skipped. No Terminal. A Mac with an Intel chip is told describing needs an
  Apple one. All set mentions it in one line.
- **Describe only at night:** a switch in Describe; describing then waits for
  10 pm and stops at 7 am.
- **Setup, simpler:** 01's two choices say one line each (the rest behind ⓘ),
  and "This archive" says what it is for the choice made: the drive footage is
  copied to, or where Rushes keeps its records while footage stays on its drives.

## 0.12.10 — October 2026

- **Updating shows itself:** Update to … (in the menu or the window) opens the
  window, where each step turns and becomes a ✓ (downloading, checked as signed
  by its author, putting it in place). The new version's window then opens by
  itself and says ✓ Updated. Before, Rushes was still for a few seconds, quit
  and came back, with nothing said.
- **Overview's notes are drawn again:** the ⓘ's style (0.12.4) had taken over
  every note of the plain kind ("Updating search", "Ready to index …"), drawing
  it as a small circle. The cache has no note of its own any more: its tile says
  it and opens Cache.
- **The default password, said truly:** on a Mac, it says only this Mac can
  open Rushes (other devices are refused until it is changed), and **Change the
  password** goes straight to the form, ready to type. On a NAS it still says
  anyone on the network can open it.

## 0.12.9 — October 2026

- **The window says what it is doing while it does it:** each step of
  installing announces itself on a line with a turning circle ("Restarting the
  background service …") before it starts, and becomes a ✓ when it is done; the
  same on the Full Disk Access page. It was still for a few seconds before.
- **"All set" on a Mac where Rushes runs:** it said Rushes did "your Rushes
  server's copying", the words for a Mac working for a NAS.
- The first version that can arrive by **Update to …** from GitHub.

## 0.12.8 — October 2026

- **Release files carry their version in their names** (`Rushes 0.12.8.zip`,
  `Rushes Watcher 0.12.8.zip`, `Rushes 0.12.8.dmg`); the app looks for its
  version's zip. The first release published on GitHub.

## 0.12.7 — October 2026

- **The menu bar menu, cleaner:** what it is doing now and the last thing that
  happened (from Activity, not its log); **Open Rushes** once, and **Show the
  Rushes window** for the app's own window; the switches; Show the log,
  Collect diagnostics and Ask for help in a **Help** submenu; the version with
  **Check for updates**; **Quit**, which says when it stops a copy.
- **Updates from inside the app, from GitHub:** Rushes running on a Mac looks
  at Rushes's releases on GitHub for a newer version, and **Update to …**
  downloads it, checks it is signed by the Rushes author, puts it in place and
  starts it again: no .dmg to download, no "Apple could not verify". A Watcher
  takes its Rushes's version from GitHub when its Rushes does not have the app.
  Before, Rushes on a Mac asked itself and always said it was up to date.
- After an update, the menu says it worked, or why not.

## 0.12.6 — October 2026 (the review of 0.12.5, and a workload review)

- **A failed copy takes no space off the count:** near the free-space floor, a
  retry was stopped as "full" when it was not.
- **Delete All and Find duplicates watch their long reads:** as long as data
  keeps coming, however big the file; no data for 2 minutes and the read is
  walked away from, the file stays, and Pause stops it within seconds.
- **The checker saves its place at most every 30 seconds**, not after every
  file: 1,000 files checked wrote 90 MB of progress before, 91 KB now.
- **Remembered fingerprints stay bounded,** and those read while copying are
  kept, so a card checked once is not read again.

## 0.12.5 — October 2026 (a safety round, from an outside review)

Each change has a test that does what the review did to show the problem.

- **"Already here" means every byte.** The size and the first and last
  megabyte only find which archive files to compare; a file is left out of a
  copy only when every byte matches. The same check is asked again when the
  copy starts, and before trusting an earlier record of where a file went.
  `--paranoid` is no longer needed.
- **A copy never replaces a file.** Its temporary file is its own (a random
  name, opened only if new), and the real name is given only if nothing has
  it by then (the system's own no-replace rename). Tidy-ups, Recover and cache
  moves use the same rename.
- **Only inside the archive, where it really leads.** A folder that is a
  shortcut to somewhere else does not count as inside: nothing is copied or
  moved through it.
- **Delete All compares first.** A duplicate is deleted only if it is still the
  same, byte for byte, as the copy that stays; if that copy changed, the one
  in Recently Removed may be the last good one, and it stays. Recover forgets
  only what was deleted. Check before deleting (`verify.sh`) compares contents,
  not sizes.
- **A stuck job is not started twice.** What did not answer in time may still
  happen; until it does, it is not started again beside it.
- **Copying goes first at the disk.** Describing starts no folder while the
  helper copies, and holds one already started until the copy is done. Find
  duplicates and Delete All wait the same way.
- **Free space is checked before each file**, not only when a folder starts.
- **A remembered fingerprint is tied to the file itself** (its date to the
  nanosecond and its own number on the drive). The first Find duplicates
  after this update reads the duplicates again, once.

## 0.12.4 — October 2026 (being tried on a Mac)

- **Duplicates, as in Photos:** one button, **Find duplicates**; then what it
  found, biggest first: the copy Rushes keeps and why, and **Keep this one**
  beside any other. **Remove**, **Recover**. No rule to choose first.
- **Cache in the same shape:** how much, **Remove**, **Recover**; what is never
  touched folded away. The "my own drives" switch is gone: nothing is
  deleted by itself.
- **Recently Removed:** where Remove puts things (the folder `_duplicates` is
  renamed by itself, and Recover still finds everything). How much, since
  when, a week suggested, then **Delete All**, with Sure?; Activity says who
  deleted what.
- **One scroll bar** on Manage's pages: what sits above a page makes it
  shorter, never the window longer.
- **Setup, simpler:** a finished section is one line with **Change**; This
  archive is name · drive · address, with Copy. No Helper section on a Mac
  (the app is the helper). Editors' computers is a list, with **Add an
  editor's computer** showing the steps only when pressed. The explanations
  are behind ⓘ.
- **The same words everywhere:** Remove, Recover, Recently Removed, Delete All.

## 0.12.3 — October 2026

- **The name is asked before anything else,** over the page, until it is given
  (no Not now): Activity can then say who did everything. Asked once per
  browser.

## 0.12.2 — October 2026

- **One copy, one window:** Rushes runs from where it was dragged, and the copy
  it made in the home folder's Applications before goes to the Trash. Opened
  again, its window comes to the front instead of a second one.

## 0.12.1 — October 2026

- **Rushes comes as a disk image** (`Rushes 0.12.1.dmg`): open it, and drag
  Rushes onto Applications, as Mac apps usually come. Each build carries its
  number in its name.
- **Upload from a phone asks what Ingest asks:** the department and what it
  was. The name is the one the phone's browser was given; the day comes from
  the files, shown, and can be changed.

## 0.12.0 — October 2026

- **Rushes on a Mac, with the archive on a drive it sees** (the first step of
  the Mac app, ROADMAP.md → Order 1): in Rushes Helper's setup, **Choose the
  drive…** instead of an address. Rushes then runs inside the app, with its own
  PHP; the minute's work is done by the app (`runner.py`): the search update,
  the file list, free space, the daily database copy. **Open Rushes** opens
  Search. Editors' computers (Rushes Watcher) can pair with it while other
  devices are let in.
- **Duplicates and caches on a Mac:** the scan is done by Rushes itself (no
  container): files of the same size, read in full, remembered so a scan
  again reads only what changed. The plan, the move, putting back and the
  check work as on a NAS. On a person's own drives, caches that rebuild are
  deleted (Manage → Cache → These are my own drives); otherwise moved aside.
- **Capture One's adjustments and Resolve's gallery stills are left alone:**
  they were on the cache list, but they are someone's work.
- **Overview and Setup speak of the Mac** when Rushes runs on one, with free
  space limits that fit a laptop's drive.
- **The tidy-up takes folders already in the archive,** not only what Rushes
  copied in: an old server's layout or a drive's own folders move onto the
  shelf into their department's folder (a misspelt old name is matched),
  recorded, undoable and relinkable as before; their old top folder goes once
  empty.
- **Drives that come and go** (Setup 01: Leave media on its own drives): each
  drive known by its own ID and listed where it is; an unplugged drive stays
  in Search and says to plug it in; it is listed again when it comes back,
  under any name. Setup says what is on each drive (footage, caches, copies).
  Duplicates move aside within one drive only; the same file on two drives is
  shown and left alone.
- **Rushes Helper is called Rushes** now: it holds Rushes itself, with an ID of
  its own (`org.rushes.app`), so macOS lists it as Rushes; it asks for Full
  Disk Access once more. Rushes Helper's background service and old copies go
  to the Trash when it is set up.
- **The Rushes app's window is a side panel of pages:** Overview, Activity,
  Work, Archive, Other devices, Help. **Open Rushes** is the one coloured
  button, and says **Starting Rushes …** until Rushes answers; there is no row
  of buttons at the bottom any more.
- **Activity says what happened and who did it,** in plain sentences: what
  came in, what went out (a pull made, a pull downloaded), what changed, copies
  checked, problems. Manage and the app tell the same story. A name is asked
  once in each browser (never an account); editors' computers are known by
  their pairing.
- **Rushes Helper's window opens at once,** whatever Rushes is doing: what
  Rushes says is asked in the background (a Rushes that did not answer made
  each look take 20 seconds). **Where Rushes is…** moves a Helper set up for a
  NAS to a drive on this Mac.
- **Other devices, if you want:** a switch lets phones and computers on the
  network (or Tailscale) open it, only after Rushes' first password is changed,
  and only signed in with it.

## 0.11.0 — October 2026

- **Upload from a phone:** photos and video straight into a shoot folder, the way
  a card goes in: your name, the department, what it was and the day; the
  files whole and unchanged, in checked pieces that carry on after a dropped
  connection; then the helper puts them in the archive like a card. A receipt
  at the end, to send to yourself.
- **The archive itself can be the shelf** (Reorganize 00): departments and
  Projects straight at its top. A department's link to a folder counts only
  while that folder is on the shelf, so a new folder takes the department's
  proper name, never an old shelf's misspelt one.
- **A file already at the destination is read in full** before a copy counts
  it as done: it may not be Rushes' own copy.
- **Upload after a Safari restart** comes back filled in and says how to carry
  on; departments are listed A to Z in Upload and Ingest.
- **The NAS's disks on Overview:** a RAID rebuilding (how far, how long left,
  from the system's own numbers) or missing a disk is said at the top; the
  runner reads it once a minute (/proc/mdstat), with what each turn costs.

## 0.10.2 — October 2026

- **Duplicates asks about folders where it matters:** Manage → Duplicates lists
  the folders holding the most copies, with how many would move and stay, and
  each is Normal, Stopover or Whole cards with one press. Setup no longer asks
  for folder names.
- The panel says when that look was already carried out (the numbers are
  then what moved, not what would), and fits a phone: names above the buttons.
- **Rushes on a phone** (on the office network, or from anywhere through a VPN
  such as Tailscale): the Mac apps' downloads and install steps step aside on a
  phone or tablet, with a line saying they are installed from a Mac; the top
  bar's slow note is short; the search hint fits.
- **One menu on a phone:** ☰ opens every page of Rushes, grouped (Find and
  bring in, Manage the archive, System), the current one marked; the bar says
  which page this is. Search's filter row fades at its edge to show there is more.

## 0.10.1 — October 2026

- **One Rushes icon on a Mac** that runs both apps: the Helper's menu has a
  section for each, and the Watcher hides its own icon while the Helper runs.
- **Setup 06, plain:** a Download Rushes Watcher button (or a link to send),
  name and pair, and every editor's computer in a list, with when it was last
  heard from and its last saved project.
- **The stock library lives in Projects** (`Projects/Stock Library`), beside the
  editors' folders, shared and stored once; nothing to set up.

## 0.10.0 — October 2026

- **Editors' work, kept per computer.** Editors save Premiere projects
  wherever they like. Rushes Watcher finds them (Spotlight) and sends Rushes
  the files they use, over the network, in checked pieces; when Premiere is
  quit, a dated copy of each project, pointed at the archive's copies, and
  what is new in its **Output** folder (made beside the project). Rushes keeps
  them in `Projects/<computer>/<project>/` beside the departments. Nothing on
  the editor's computer is moved or changed.
- **Only a name is chosen:** Setup → 06 asks the computer's name when pairing.
  The Projects and Deliveries shares are gone; editors write nowhere in the
  archive.
- **Deliverables in Search:** everything in Output folders, as its own section.
- Duplicates never moves anything in Projects or the stock library.
- **Switches in Manage, as in Rushes Helper:** Copy footage, Describe footage,
  Check copies, Reconnect network drives by itself, and Rushes on the server,
  each on or off with one line saying what off means. They act at once.
- **A share that goes away is written down:** Rushes Helper notes when a network
  share disappears from the Mac, whether it had touched it lately and what it
  was doing, whether the server still answers, and macOS's own messages from
  that minute (`~/archive-pilot/drops/`), so a drop can be traced.
- **Stop Rushes on the server from Manage:** beside Pause copying on Overview
  (and on the runner's line in What runs by itself), the same as putting
  `STOP` in the web folder.

## 0.9.3 — October 2026

- **Updates of the apps only when you say so.** No app updates by itself any
  more: once a week it asks Rushes whether there is a newer one (or at once,
  **Check for updates** in its menu), and offers **Update to …**; nothing
  changes until it is pressed.
- **No asking on a timer for the helper's code:** every answer Rushes gives to
  the helper's queue question carries a mark of the helper's code, and the
  helper looks for new code only when that mark changes.

## 0.9.2 — October 2026

- **The apps update themselves from Rushes.** When Rushes is a newer version,
  Rushes Helper and Rushes Watcher take the same signed app from it, check it
  (its version, and the Rushes author's certificate), put it in place and
  start again: settings, pairing and macOS permissions stay. By themselves
  between jobs (once an hour), or at once with **Update to …** in the menu
  bar or the window. No more downloading and replacing.
- **Pairing by copy and paste:** Setup shows the code in a box with a Copy
  button; the apps have **Paste the code from Rushes**. Setup says
  "Paired ✓" the moment it happens.
- **The menu bar icon is the Rushes mark,** dimmed when paused or cut off
  from Rushes, with "!" when it needs you.

## 0.9.1 — October 2026

- **Rushes Helper:** the box to type the pairing code is always in its window
  until this Mac is paired, even when Rushes is slow to answer; pairing waits
  up to 30 seconds for Rushes.
- **Rushes Helper brings the helper's code with it** (a signed release),
  installed when newer than the one in place: a new app works at once, even
  before Rushes can be asked.
- **Manage answers fast on a busy archive:** the archive's totals and the
  holding-folder check are worked out once per catalogue update, not on every
  look (a rebuilding disk made Overview and the Helper's window time out).

## 0.9.0 — October 2026

The first numbered version: everything installed on install day.

- **Projects in and out:** Rushes Watcher on editors' computers keeps every
  project and what it uses; the helper takes deliveries in; the stock library
  in Search; Manage → Editors' projects; resting, moved aside, Bring it back.
- **Always in sight:** Rushes Helper and Rushes Watcher show their state and
  switches in the menu bar; no icon, nothing running.
- **Trust:** the helper's code only updates to signed releases; pairing (one
  helper, any number of Watchers); pages refuse buttons pressed from other
  websites.
- **The archive's own folders are settings,** not code: the shelf
  (Reorganize → 00) and the duplicate rules (Setup → 05).
- Taking everything with you (open formats), playing proxies in Search,
  FCPXML pulls, relinking projects after a tidy-up.

Before 0.9.0, versions had no number; the apps said 1.0.
