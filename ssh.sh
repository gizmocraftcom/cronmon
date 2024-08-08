#!/usr/bin/env bash

ssh cronmon-prod@cronmon.gizmocraft.net -t "cd /home/cronmon-prod/cronmon.gizmocraft.net ; echo \"\"; echo \"Working directory:\"; pwd; echo \"\"; exec \$SHELL -l"
