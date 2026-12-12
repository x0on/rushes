"""One word for one thing in what a person reads (tests/words.py says which, and where)."""
import unittest, words
class Words(unittest.TestCase):
    def test_the_pages_use_one_word_for_one_thing(self):
        self.assertEqual(["%s:%d [%s] …%s…" % x for x in words.found()], [])
if __name__ == "__main__":
    unittest.main()
