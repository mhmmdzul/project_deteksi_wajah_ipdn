# predict.py (Versi Asli dengan MTCNN dan Confidence Threshold)

import sys
import cv2
import numpy as np
from facenet_pytorch import InceptionResnetV1, MTCNN
import torch
import pickle

# --- FUNGSI-FUNGSI PENTING ---
device = torch.device('cuda' if torch.cuda.is_available() else 'cpu')
mtcnn = MTCNN(image_size=160, margin=20, min_face_size=20, device=device, keep_all=False)
facenet = InceptionResnetV1(pretrained='vggface2').eval().to(device)

def get_embedding_from_image(img):
    if img is None:
        return None
    img_rgb = cv2.cvtColor(img, cv2.COLOR_BGR2RGB)
    face = mtcnn(img_rgb)
    if face is not None:
        with torch.no_grad():
            embedding = facenet(face.unsqueeze(0).to(device))
        return embedding.squeeze().cpu().numpy()
    return None

# --- BAGIAN UTAMA SCRIPT ---
def main():
    image_path = sys.argv[1]

    # Muat model dan label encoder
    try:
        with open('face_classifier.pkl', 'rb') as f:
            clf = pickle.load(f)
        with open('label_encoder.pkl', 'rb') as f:
            label_encoder = pickle.load(f)
    except FileNotFoundError:
        print("Error: Model 'face_classifier.pkl' atau 'label_encoder.pkl' tidak ditemukan.")
        sys.exit(1)

    # Baca gambar
    img = cv2.imread(image_path)
    if img is None:
        print("Error: Gagal membaca gambar.")
        sys.exit(1)

    # Dapatkan embedding
    embedding = get_embedding_from_image(img)

    if embedding is None:
        print("Wajah tidak terdeteksi")
    else:
        # Tentukan ambang batas kepercayaan (Anda bisa sesuaikan nilainya)
        CONFIDENCE_THRESHOLD = 0.35 # Kita pakai 0.50 yang lebih longgar

        # Dapatkan probabilitas untuk setiap kelas
        probabilities = clf.predict_proba([embedding])[0]

        # Dapatkan probabilitas tertinggi dan indeksnya
        max_probability = np.max(probabilities)
        pred_class_idx = np.argmax(probabilities)

        # Cek apakah probabilitas tertinggi melampaui ambang batas
        if max_probability >= CONFIDENCE_THRESHOLD:
            predicted_name = label_encoder.inverse_transform([pred_class_idx])[0]
            print(f"{predicted_name}")
        else:
            print("Tidak Dikenali")

if __name__ == "__main__":
    main()