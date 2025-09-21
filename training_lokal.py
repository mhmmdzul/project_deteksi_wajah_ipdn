# training_lokal.py

# -*- coding: utf-8 -*-
import zipfile
import os
import shutil
import random
import cv2
import numpy as np
from facenet_pytorch import InceptionResnetV1, MTCNN
from sklearn.svm import SVC
from sklearn.preprocessing import LabelEncoder
from sklearn.metrics import accuracy_score
import albumentations as A
import torch
import matplotlib.pyplot as plt

print("--- Langkah 1: Mempersiapkan Dataset ---")

# Path file zip (di folder yang sama dengan script ini)
zip_path = "Dataset.zip"

# Folder tujuan ekstraksi
extract_folder = "dataset_face"

# Cek apakah dataset sudah diekstrak
if not os.path.exists(extract_folder):
    print(f"Mengekstrak file {zip_path}...")
    # Membuat folder tujuan jika belum ada
    os.makedirs(extract_folder, exist_ok=True)
    # Ekstraksi file zip
    try:
        with zipfile.ZipFile(zip_path, 'r') as zip_ref:
            zip_ref.extractall(extract_folder)
        print(f"File berhasil diekstrak ke: {extract_folder}")
    except FileNotFoundError:
        print(f"ERROR: File '{zip_path}' tidak ditemukan. Pastikan file tersebut ada di folder yang sama dengan script ini.")
        exit() # Hentikan script jika file zip tidak ada
else:
    print("Folder dataset sudah ada, proses ekstraksi dilewati.")

# Path dataset awal (sesuaikan jika nama folder di dalam zip berbeda)
# Asumsi setelah diekstrak, strukturnya adalah: dataset_face/Dataset/NamaOrang/...
dataset_dir = os.path.join(extract_folder, "Dataset") 

# Path output train dan validation
output_train = os.path.join(extract_folder, "train")
output_val = os.path.join(extract_folder, "val")

# Cek apakah pembagian data sudah dilakukan
if not os.path.exists(output_train) or not os.path.exists(output_val):
    print("Membagi dataset menjadi data training dan validasi...")
    # Buat folder train dan val
    os.makedirs(output_train, exist_ok=True)
    os.makedirs(output_val, exist_ok=True)

    # Persentase split
    split_ratio = 0.8  # 80% train, 20% val

    # Loop setiap kelas (folder)
    for class_name in os.listdir(dataset_dir):
        class_path = os.path.join(dataset_dir, class_name)

        if os.path.isdir(class_path):
            # Buat folder kelas di train dan val
            train_class_path = os.path.join(output_train, class_name)
            val_class_path = os.path.join(output_val, class_name)
            os.makedirs(train_class_path, exist_ok=True)
            os.makedirs(val_class_path, exist_ok=True)

            images = os.listdir(class_path)
            random.shuffle(images)
            train_count = int(len(images) * split_ratio)

            for i, img in enumerate(images):
                src = os.path.join(class_path, img)
                if i < train_count:
                    shutil.copy(src, os.path.join(train_class_path, img))
                else:
                    shutil.copy(src, os.path.join(val_class_path, img))

    print("Pembagian dataset selesai!")
else:
    print("Folder train dan val sudah ada, pembagian data dilewati.")


print("\n--- Langkah 2: Preprocessing & Transfer Learning ---")

# Setup model untuk deteksi & embedding wajah
device = torch.device('cuda' if torch.cuda.is_available() else 'cpu')
print(f"Menggunakan device: {device}")
mtcnn = MTCNN(image_size=160, margin=20, min_face_size=20, device=device)
facenet = InceptionResnetV1(pretrained='vggface2').eval().to(device)

# Fungsi untuk augmentasi
transform = A.Compose([
    A.RandomBrightnessContrast(p=0.5),
    A.HorizontalFlip(p=0.5),
    A.ShiftScaleRotate(shift_limit=0.05, scale_limit=0.05, rotate_limit=10, p=0.5)
])

def augment_image(img):
    img_rgb = cv2.cvtColor(img, cv2.COLOR_BGR2RGB)
    augmented = transform(image=img_rgb)
    return cv2.cvtColor(augmented['image'], cv2.COLOR_RGB2BGR)

# Fungsi untuk ekstrak embedding wajah
def get_embedding(img_path, augment=False):
    img = cv2.imread(img_path)
    if img is None:
        print(f"Error loading image: {img_path}")
        return None
    if augment:
        img = augment_image(img)
    img_rgb = cv2.cvtColor(img, cv2.COLOR_BGR2RGB)
    face = mtcnn(img_rgb)
    if face is not None:
        with torch.no_grad():
            embedding = facenet(face.unsqueeze(0).to(device))
        return embedding.squeeze().cpu().numpy()
    return None

# Load dataset & ekstrak embedding
def load_dataset(dataset_path, augment_times=2):
    X, y = [], []
    for person_name in os.listdir(dataset_path):
        person_folder = os.path.join(dataset_path, person_name)
        if not os.path.isdir(person_folder):
            continue
        print(f"  Memproses folder: {person_name}")
        for img_file in os.listdir(person_folder):
            img_path = os.path.join(person_folder, img_file)
            emb = get_embedding(img_path)
            if emb is not None:
                X.append(emb)
                y.append(person_name)
                # Tambahkan augmentasi
                for _ in range(augment_times):
                    emb_aug = get_embedding(img_path, augment=True)
                    if emb_aug is not None:
                        X.append(emb_aug)
                        y.append(person_name)
    return np.array(X), np.array(y)

# Path yang sudah disesuaikan untuk dijalankan secara lokal
train_dir = output_train
val_dir = output_val

print("Membaca dan memproses train set...")
X_train, y_train = load_dataset(train_dir)
print("Membaca dan memproses val set...")
X_val, y_val = load_dataset(val_dir, augment_times=0)  # val tidak di-augmentasi

print("\n--- Langkah 3: Melatih Classifier ---")
label_encoder = LabelEncoder()
y_train_enc = label_encoder.fit_transform(y_train)
y_val_enc = label_encoder.transform(y_val)

clf = SVC(kernel='linear', probability=True)
clf.fit(X_train, y_train_enc)

print("\n--- Langkah 4: Evaluasi Model ---")
y_pred = clf.predict(X_val)
acc = accuracy_score(y_val_enc, y_pred)
print(f"Akurasi validation: {acc*100:.2f}%") # Akurasi dikali 100, bukan 98

# Fungsi prediksi gambar baru
def predict_image(img_path):
    emb = get_embedding(img_path)
    if emb is None:
        return "Wajah tidak terdeteksi"
    pred_class = clf.predict([emb])[0]
    return label_encoder.inverse_transform([pred_class])[0]

print("\n--- Langkah 5: Melakukan Prediksi pada Gambar Tes ---")
# Path gambar tes (pastikan file ini ada di folder yang sama)
test_image_path = "zul2.jpg" 

if os.path.exists(test_image_path):
    img = cv2.imread(test_image_path)
    img_rgb = cv2.cvtColor(img, cv2.COLOR_BGR2RGB)

    predicted_name = predict_image(test_image_path)

    plt.imshow(img_rgb)
    plt.axis('off')
    plt.title(f"Prediksi: {predicted_name}")
    print(f"Hasil Prediksi untuk '{test_image_path}': {predicted_name}")
    plt.show() # Akan membuka jendela baru untuk menampilkan gambar
else:
    print(f"ERROR: File tes '{test_image_path}' tidak ditemukan.")