#!/bin/sh

# Exit on Ctrl+C and kill children
trap 'echo "Stopping..."; kill 0; exit' INT TERM


# Start processes in background
php -S 127.0.0.1:8789 &
PID1=$!

ngrok http 8789  &
PID2=$!

echo "Started processes: $PID1, $PID2"
echo "Press Ctrl+C to stop"

# Wait for both
wait $PID1 $PID2
