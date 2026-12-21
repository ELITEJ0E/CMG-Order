import sys

from ingestion.run import main

if __name__ == "__main__":
    main(["--source", "eios", *sys.argv[1:]])
