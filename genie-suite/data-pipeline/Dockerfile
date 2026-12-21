# The data pipeline's runner (python -m runner, runner/): it runs the loads and builds queued in each warehouse's run
# queue (schema pipeline). Build context: data-pipeline/ (infra/docker/docker-compose.yml, service `runner`). Python
# only: no app's code is in here.

FROM debian:12-slim AS base

# pyodbc's wheel links unixODBC, and the Tenants' sources on SQL Server (EIOS) need Microsoft's ODBC Driver 18, from
# Microsoft's repository for this Debian release.
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates curl \
    && curl -fsSL -o /tmp/packages-microsoft-prod.deb \
        "https://packages.microsoft.com/config/debian/$(. /etc/os-release && echo "$VERSION_ID")/packages-microsoft-prod.deb" \
    && dpkg -i /tmp/packages-microsoft-prod.deb \
    && rm /tmp/packages-microsoft-prod.deb \
    && apt-get update \
    && ACCEPT_EULA=Y apt-get install -y --no-install-recommends unixodbc msodbcsql18 \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# --- build: the locked dependencies, dbt's packages and a Python uv manages ---
FROM base AS build

COPY --from=ghcr.io/astral-sh/uv:0.11.16 /uv /usr/local/bin/uv

ENV UV_PYTHON_INSTALL_DIR=/opt/uv-python \
    UV_PYTHON_PREFERENCE=only-managed \
    UV_COMPILE_BYTECODE=1 \
    UV_LINK_MODE=copy

WORKDIR /data-pipeline

COPY pyproject.toml uv.lock ./
RUN uv sync --frozen --no-dev --no-install-project --python 3.12

COPY . ./
# Each product's dbt project installs its packages; the shared one (dbt/shared) is linked, not copied.
RUN uv sync --frozen --no-dev --python 3.12 \
    && .venv/bin/dbt deps --project-dir dbt/dashboard --profiles-dir dbt \
    && .venv/bin/dbt deps --project-dir dbt/cdp --profiles-dir dbt

# --- runtime: the runner, which starts each run's process from the same environment ---
FROM base AS runtime

# Not root: a run executes dbt and dlt, which need only to write dbt's target/ and logs/ (in each project) and dlt's
# local state (DLT_DATA_DIR, compose's volume dlt_state, which a new volume takes from this image's /var/lib/dlt).
RUN groupadd --system --gid 10001 runner \
    && useradd --system --uid 10001 --gid runner --home-dir /data-pipeline --no-create-home --shell /usr/sbin/nologin runner \
    && install -d -o runner -g runner /var/lib/dlt

COPY --from=build /opt/uv-python /opt/uv-python
COPY --from=build --chown=runner:runner /data-pipeline /data-pipeline

WORKDIR /data-pipeline

# The locked environment as built: nothing is resolved or downloaded at run time.
ENV PATH=/data-pipeline/.venv/bin:$PATH \
    PYTHONUNBUFFERED=1

# Stopping the container stops the runner, which stops the run in progress and fails it (compose gives it 30 s).
STOPSIGNAL SIGTERM
USER runner
ENTRYPOINT ["python", "-m", "runner"]
CMD ["serve"]
