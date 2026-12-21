import sys

from ingestion.run import main

if __name__ == "__main__":
    main(["--source", "mp_api", *sys.argv[1:]])
