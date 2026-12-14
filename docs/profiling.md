# Profiling

Pass `--profile` to print total command time in milliseconds, or set `ARRANGER_PROFILE=1`:

```sh
php arranger install --profile
ARRANGER_PROFILE=1 php arranger update
```

`ARRANGER_START` and `ARRANGER_END` expose `hrtime(true)` nanosecond values. `DEPENDENCIES_START` and `DEPENDENCIES_END` are aliases.
