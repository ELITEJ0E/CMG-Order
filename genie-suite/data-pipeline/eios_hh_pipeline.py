import sys

from ingestion.run import main

if __name__ == "__main__":
    argv = list(sys.argv[1:])
    if "--source" not in argv:
        argv = ["--source", "eios_hh", *argv]
    if "--tenant" not in argv:
        argv = ["--tenant", "hh", *argv]
    main(argv)
