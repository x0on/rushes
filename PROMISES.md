# Promises

What Rushes always does, or never does. Each was decided once, usually after getting it wrong, and each names the
check that holds Rushes to it: `tests/test_agree.py` fails if a promise here names a check that is not there, and
GitHub runs every check on every push (`sh tests/all.sh`). A line is added here whenever something is settled.

A promise is not taken away by taking its check away: changing a line here is a decision, made with the owner.

## Search

- Search shows everything it found, a page at a time; it never keeps to itself what it thinks is best. — `tests/test_server.php`: “Search: every video found can be reached, a page at a time”
- Cache files are not part of Search at all. — `tests/test_server.php`: “Search: a cache file is never part of it”
- The words offered to narrow a search are single words. — `tests/test_server.php`: “Search: the words offered to narrow it are single words”

- A result is shown once: videos found by what they show, then what was found by name; the next ones load as you scroll. — `tests/test_server.php`: “Search: a result is on one page only”
- Search looks words up in an index and gives exactly what reading everything would give, also while files come, move and go. — `tests/test_fast.php`: “searches give the same with the index and without”
- Search does not grow slow unnoticed: with the index it takes less than half the time of reading everything, or the check fails. — `tests/test_fast.php`: “Search looks words up, it does not read everything”
- A click plays a video where it is; Properties stay shut until asked for (right-click, or the i). — `tests/test_agree.py`: “test_search_plays_in_the_grid_and_keeps_properties_shut_until_asked”
- One video plays at a time: a player is stopped before it leaves the page, and Pause pauses. — `tests/test_agree.py`: “test_a_player_is_stopped_before_it_leaves_the_page”

## Speed

- One slow request never holds up another. — `tests/test_no_waiting.sh`: “a slow request does not make the next one of the same browser wait”
- No page opens empty. — `tests/test_no_waiting.sh`: “a page still loading shows it, the same way everywhere”

## File in

- Nothing moves before Review and move. — `tests/test_check_guesses.sh`: “nothing moves before Review and move”
- Years and months are one question, never one each. — `tests/test_check_guesses.sh`: “years and months are one question, not one each”
- What a department has already is not filed there twice. — `tests/test_check_guesses.sh`: “a video a department has already, stay where they are”
- Removing a folder says first how many of its videos have no other copy. — `tests/test_check_guesses.sh`: “before a folder is removed: how many of its videos have no other copy in the archive”
- Putting a whole move back asks first. — `tests/test_check_guesses.sh`: “Put back asks first”

## Describe

- A folder is added by clicking, never only by typing. — `tests/test_folders_offered.sh`: “+ Add folder walks the offered folders by clicking”
- A folder left out on purpose is not brought up again for a month. — `tests/test_folders_offered.sh`: “Not now: left alone for a month, then said again”
- A row's buttons act on that row's folder. — `tests/test_describe_page.js`: “every row knows its folder: its buttons act on it”
- The page and the runner count what could not be made the same way. — `tests/test_server.php`: “the page counts what could not be made the way the runner does”

## Drives

- The archive is kept playable and described by itself unless someone turns that off; a drive only when its switch is turned on. — `tests/test_server.php`: “the archive is kept described by itself unless someone turns that off”
- A folder is not done because its run ended: one with videos that have no preview is asked for again by itself. — `tests/test_server.php`: “a folder marked done with videos that have no preview is asked for again by itself”
- Rushes never tries for ever: an hour, a day, a week, then the folder is left and said to need a person. — `tests/test_server.php`: “after that the folder is left, and said to need a person”
- Footage filed into a folder that was already done is taken up. — `tests/test_server.php`: “footage filed into a folder later starts it afresh”
- The switch puts every folder with videos on the list once, never one that is on it already or was left out. — `tests/test_server.php`: “the switch on: folders go on the list whole”
- The switch passes by footage that is waiting to be filed. — `tests/test_server.php`: “the switch on: footage waiting to be filed is passed by”
- Nothing is taken away in the version that brings its replacement: Describe stays while the drive's page learns to do its work. — `tests/test_folders_offered.sh`: “+ Add folder walks the offered folders by clicking”

## Previews and describing

- What is not footage (editing caches, a code project's files, empty files) gets no preview and no description. — `tests/test_mac_runner.py`: “test_what_is_not_footage_is_passed_by_and_a_broken_file_is_tried_once”
- One rule for what is not footage, in the pages, the runner, the helper and the NAS scripts. — `tests/test_agree.py`: “test_what_is_not_footage_is_the_same_rule_everywhere”
- An archive that goes away mid-run is waited for; its files are never counted as failed, nor the folder as done. — `tests/test_mac_runner.py`: “test_an_archive_that_goes_away_is_waited_for_and_never_called_done”

## Pulls

- A pull copied to work on is copies only: the originals are read, never moved or changed; two clips of one name are both kept. — `tests/test_mac_runner.py`: “test_a_pull_is_copied_to_work_on_and_the_originals_are_only_read”

- The Premiere panel and Rushes agree on what is asked and answered, and the panel imports only copies the runner says it made. — `tests/test_agree.py`: “test_the_panel_is_whole_and_asks_for_what_rushes_answers”

- A folder is asked for by its own name, whatever marks are in it (an apostrophe, a #); only a path that climbs out is refused. — `tests/test_mac_runner.py`: “test_previews_of_a_kept_drive_live_on_the_archive”

## Safety

- The Viewer answers a search as Rushes does: the same videos, files, counts, order and pages. — `tests/test_viewer.sh`: “the Viewer answers as Rushes does”
- The Viewer holds only the archive's own videos and pictures; its lists are never left where Rushes' web server could hand them out. — `tests/test_mac_runner.py`: “test_written_once_for_each_copy_and_never_half”
- A request pasted into Rushes makes a pull only from clips whose number and name both agree; a request with a part missing makes nothing. — `tests/test_viewer.sh`: “a request with a part missing makes nothing”
- A job holds only the lines Rushes wrote: a line break in a value never adds one, and the first line that names a field is the one that counts. — `tests/test_helper.sh`: “a line break in a job”
- Tidy up never reads through a link that leads out of the archive. — `tests/test_browse.sh`: “a link that points out of the archive is not followed”
- The parts list says what the code really downloads, at the versions it downloads them, and every part in it is credited. — `tests/test_agree.py`: “test_the_list_says_what_the_code_fetches”
- Until a helper is paired, its doors answer only the machine Rushes runs on. — `tests/test_pair.sh`: “not paired yet: a helper on another machine is given nothing”
- An app is never built, and a release never passes unseen, without xxHash: the build stops, and what is inside each release is checked on GitHub. — `tests/test_agree.py`: “test_a_build_without_xxhash_is_refused_and_a_release_without_it_shows”
- A helper that proves its copies without XXH3 is said, in Activity and on Overview; and Check copies never starts reading the archive by itself the first time it can. — `tests/test_helper.sh`: “the first time XXH3 is there, Check copies is ready and switched off”
- A file someone sends in is never run, whatever its name. — `tests/test_router.sh`: “was run”
- The helper runs only code signed with the release key. — `tests/test_menu.py`: “test_installed_when_newer_and_signed”
