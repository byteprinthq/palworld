# The image for the pretended server of tests/game.py: it runs the start command the way the usual images do.
# docker build -t byteprint-palworld-test:1 tests
FROM byteprint-game:1
CMD ["bash", "-c", "cd /home/container; START=$(echo ${STARTUP} | sed -e 's/{{/${/g' -e 's/}}/}/g'); eval ${START}"]
