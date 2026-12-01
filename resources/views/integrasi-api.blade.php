
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Integrasi API Destinasi</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 30px;
            background: #f5f6fa;
        }

        h1 {
            color: #263238;
        }

        .destination {
            background: white;
            padding: 18px;
            margin-bottom: 15px;
            border-radius: 10px;
            box-shadow: 0 2px 6px #ddd;
        }

        .status {
            margin-bottom: 20px;
            color: #555;
        }
    </style>
</head>
<body>

    <h1>Daftar Destinasi Wisata Banyuwangi</h1>

    <p class="status" id="status">
        Mengambil data dari REST API...
    </p>

    <div id="destination-list"></div>

    <script>
        fetch('/api/destinations')
            .then(response => {
                if (!response.ok) {
                    throw new Error('Gagal mengambil data API');
                }
                return response.json();
            })
            .then(result => {
                const container =
                    document.getElementById('destination-list');

                const status =
                    document.getElementById('status');

                if (!result.success) {
                    throw new Error(result.message);
                }

                status.textContent =
                    'Data berhasil diambil dari REST API.';

                result.data.forEach(destination => {
                    const card = document.createElement('div');
                    card.className = 'destination';

                    const name = document.createElement('h2');
                    name.textContent = destination.name;

                    const location = document.createElement('p');
                    location.textContent =
                        'Lokasi: ' + destination.location;

                    const description = document.createElement('p');
                    description.textContent =
                        destination.description;

                    card.appendChild(name);
                    card.appendChild(location);
                    card.appendChild(description);

                    container.appendChild(card);
                });
            })
            .catch(error => {
                document.getElementById('status').textContent =
                    'Terjadi kesalahan: ' + error.message;
            });
    </script>

</body>
</html>
