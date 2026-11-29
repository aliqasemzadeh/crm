@once
<script>
    window.repairCameraCapture = function (propertyName) {
        return {
            propertyName: propertyName || 'devicePhotos',
            isOpen: false,
            stream: null,
            error: null,
            async open() {
                this.error = null;
                this.isOpen = true;
                await this.$nextTick();
                await this.start();
            },
            async start() {
                try {
                    if (! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia) {
                        this.error = @js(__('app.repair_camera_denied'));
                        return;
                    }

                    this.stream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: { ideal: 'environment' } },
                        audio: false,
                    });

                    if (this.$refs.video) {
                        this.$refs.video.srcObject = this.stream;
                        await this.$refs.video.play();
                    }
                } catch (e) {
                    console.error(e);
                    this.error = @js(__('app.repair_camera_denied'));
                }
            },
            stopTracks() {
                if (this.stream) {
                    this.stream.getTracks().forEach((track) => track.stop());
                    this.stream = null;
                }
                if (this.$refs.video) {
                    this.$refs.video.srcObject = null;
                }
            },
            close() {
                this.stopTracks();
                this.isOpen = false;
                this.error = null;
            },
            async capture() {
                const video = this.$refs.video;
                if (! video || ! video.videoWidth) {
                    return;
                }

                const canvas = document.createElement('canvas');
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

                const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.92));
                if (! blob) {
                    return;
                }

                const file = new File([blob], `device-${Date.now()}.jpg`, { type: 'image/jpeg' });

                await new Promise((resolve, reject) => {
                    this.$wire.uploadMultiple(
                        this.propertyName,
                        [file],
                        () => resolve(),
                        () => reject(),
                        () => {}
                    );
                });
            },
        };
    };
</script>
@endonce
