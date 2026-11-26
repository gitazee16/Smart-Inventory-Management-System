# Dipakai oleh tests/phase*.sh.
#
# - Memaksa SMARTA_ENV_FILE (default .env.testing) dan memvalidasi DB uji.
# - Bila BASE kosong, menyalakan server loopback sementara dengan DB uji.
# - Bila BASE diberikan, hanya loopback yang diterima; server tersebut harus
#   memakai environment uji yang sama.

if [ -z "${SMARTA_ENV_FILE:-}" ]; then
    SMARTA_ENV_FILE=".env.testing"
fi
export SMARTA_ENV_FILE

PHP_BIN="${PHP_BIN:-php}"

if [ ! -f "$SMARTA_ENV_FILE" ]; then
    echo "Environment uji tidak ditemukan: $SMARTA_ENV_FILE" >&2
    echo "Salin .env.testing.example menjadi .env.testing lalu jalankan php database/setup_test.php." >&2
    exit 1
fi

if ! "$PHP_BIN" -r 'require "tests/bootstrap.php";' >/dev/null; then
    exit 1
fi

TEST_ENV_SERVER_PID=""
TEST_ENV_LOG=""
TEST_ENV_HOOK=""

# Daftarkan fungsi pembersihan tambahan milik skrip pemanggil.
# Hook dijalankan sekali oleh trap milik helper ini, sebelum server dimatikan,
# sehingga skrip tidak perlu memasang trap EXIT sendiri (yang akan menimpa trap
# helper dan membuat pemanggilan test_env_cleanup menjadi ganda).
test_env_cleanup_add() {
    TEST_ENV_HOOK="$1"
}

test_env_cleanup() {
    if [ -n "${TEST_ENV_HOOK:-}" ]; then
        local hook="$TEST_ENV_HOOK"
        TEST_ENV_HOOK=""
        "$hook" || true
    fi

    if [ -n "${TEST_ENV_SERVER_PID:-}" ]; then
        kill "$TEST_ENV_SERVER_PID" 2>/dev/null || true
        wait "$TEST_ENV_SERVER_PID" 2>/dev/null || true
        TEST_ENV_SERVER_PID=""
    fi

    if [ -n "${TEST_ENV_LOG:-}" ] && [ -f "$TEST_ENV_LOG" ]; then
        rm -f "$TEST_ENV_LOG"
        TEST_ENV_LOG=""
    fi
}

trap test_env_cleanup EXIT INT TERM

BASE="${BASE:-}"
BASE="${BASE%/}"

if [ -n "$BASE" ]; then
    BASE_HOST="$("$PHP_BIN" -r 'echo strtolower((string) parse_url($argv[1], PHP_URL_HOST));' "$BASE")"
    case "$BASE_HOST" in
        127.0.0.1|localhost|::1|\[::1\]) ;;
        *)
            echo "DITOLAK: BASE hanya boleh menunjuk loopback (127.0.0.1/localhost/::1)." >&2
            exit 1
            ;;
    esac
else
    TEST_ENV_PORT="$("$PHP_BIN" -r '
        $socket = stream_socket_server("tcp://127.0.0.1:0", $errno, $error);
        if ($socket === false) { fwrite(STDERR, $error); exit(1); }
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        echo (int) substr($name, strrpos($name, ":") + 1);
    ')" || exit 1

    TEST_ENV_LOG="$(mktemp)"
    "$PHP_BIN" -S "127.0.0.1:$TEST_ENV_PORT" -t public public/router.php >"$TEST_ENV_LOG" 2>&1 &
    TEST_ENV_SERVER_PID=$!
    BASE="http://127.0.0.1:$TEST_ENV_PORT"

    TEST_ENV_READY=0
    for _ in $(seq 1 50); do
        TEST_ENV_CODE="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/login" 2>/dev/null || true)"
        if [ "$TEST_ENV_CODE" = "200" ]; then
            TEST_ENV_READY=1
            break
        fi
        if ! kill -0 "$TEST_ENV_SERVER_PID" 2>/dev/null; then
            break
        fi
        sleep 0.2
    done

    if [ "$TEST_ENV_READY" != "1" ]; then
        echo "Server uji gagal menyala di $BASE." >&2
        [ -f "$TEST_ENV_LOG" ] && tail -20 "$TEST_ENV_LOG" >&2
        exit 1
    fi
fi

export BASE
