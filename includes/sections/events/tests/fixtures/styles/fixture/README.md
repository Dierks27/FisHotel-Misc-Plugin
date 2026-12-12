# Fixture style (tests only)

A reveal style that exists only for the contract tests: a short shuffle of
at most twelve rows (Math.random for the look only) that lands on
`view.result.winners`. It is the smallest style that keeps the whole style
contract, so the behaviour test always has a folder to run on.
