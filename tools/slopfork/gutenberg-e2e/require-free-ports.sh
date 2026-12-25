#!/usr/bin/env bash
#
# Fails when something already listens on one of the ports: require-free-ports.sh <port>...
#
# Two servers can share a port, one on 127.0.0.1 and one on ::1. The tests would then log in to the other site and
# delete its content, so both addresses have to be free.

set -euo pipefail

for port in "$@"; do
	for host in 127.0.0.1 ::1; do
		if ( exec 3<> "/dev/tcp/$host/$port" ) 2> /dev/null; then
			echo "Port $port is in use on $host. The tests delete all content of a site, so they only start on free ports. Set PORT to another one." >&2
			exit 1
		fi
	done
done
