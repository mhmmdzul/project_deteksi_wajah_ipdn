# train_model.py (Versi Asli dengan MTCNN dan SVM)

import os
import shutil
import random
import cv2
import numpy as np
from facenet_pytorch import InceptionResnetV1, MTCNN
from sklearn.svm import SVC
from sklearn.preprocessing import LabelEncoder
import albumentations as A
import torch
import pickle

print("--- [Mulai Proses Training] ---")
print("\n[Langkah 1] Mempersiapkan dan membagi dataset...")

# Menggunakan path yang sudah disederhanakan
source_dir = os.path.join("dataset_face", "Dataset")
output_dir = "dataset_face"
output_train = os.path.join(output_dir, "train")
output_val = os.path.join(output_dir, "val")

if os.path.exists(output_train):
    shutil.rmtree(output_train)
if os.path.exists(output_val):
    shutil.rmtree(output_val)

os.makedirs(output_train, exist_ok=True)
os.makedirs(output_val, exist_ok=True)

split_ratio = 0.8
if not os.path.exists(source_dir) or not os.listdir(source_dir):
    print("[ERROR] Folder 'dataset_face/Dataset' tidak ada atau kosong. Proses dihentikan.")
    exit()

for class_name in os.listdir(source_dir):
    class_path = os.path.join(source_dir, class_name)
    if os.path.isdir(class_path):
        print(f"  - Memproses kelas: {class_name}")
        train_class_path = os.path.join(output_train, class_name)
        val_class_path = os.path.join(output_val, class_name)
        os.makedirs(train_class_path, exist_ok=True)
        os.makedirs(val_class_path, exist_ok=True)
        images = [f for f in os.listdir(class_path) if os.path.isfile(os.path.join(class_path, f))]
        random.shuffle(images)
        train_count = int(len(images) * split_ratio)
        for i, img in enumerate(images):
            src = os.path.join(class_path, img)
            if i < train_count:
                shutil.copy(src, os.path.join(train_class_path, img))
            else:
                shutil.copy(src, os.path.join(val_class_path, img))
print("Pembagian dataset selesai!")

print("\n[Langkah 2] Mempersiapkan model deteksi dan embedding wajah...")
device = torch.device('cuda' if torch.cuda.is_available() else 'cpu')
mtcnn = MTCNN(image_size=160, margin=20, min_face_size=20, device=device)
facenet = InceptionResnetV1(pretrained='vggface2').eval().to(device)

transform = A.Compose([
    A.RandomBrightnessContrast(p=0.5),
    A.HorizontalFlip(p=0.5),
    A.ShiftScaleRotate(shift_limit=0.05, scale_limit=0.05, rotate_limit=10, p=0.5)
])

def augment_image(img):
    img_rgb = cv2.cvtColor(img, cv2.COLOR_BGR2RGB)
    augmented = transform(image=img_rgb)
    return cv2.cvtColor(augmented['image'], cv2.COLOR_RGB2BGR)

def get_embedding(img_path, augment=False):
    img = cv2.imread(img_path)
    if img is None: return None
    if augment: img = augment_image(img)
    img_rgb = cv2.cvtColor(img, cv2.COLOR_BGR2RGB)
    face = mtcnn(img_rgb)
    if face is not None:
        with torch.no_grad():
            embedding = facenet(face.unsqueeze(0).to(device))
        return embedding.squeeze().cpu().numpy()
    return None

def load_dataset(dataset_path, augment_times=2):
    X, y = [], []
    for person_name in os.listdir(dataset_path):
        person_folder = os.path.join(dataset_path, person_name)
        if not os.path.isdir(person_folder): continue
        print(f"    - Mengekstrak fitur dari: {person_name}")
        for img_file in os.listdir(person_folder):
            img_path = os.path.join(person_folder, img_file)
            emb = get_embedding(img_path)
            if emb is not None:
                X.append(emb)
                y.append(person_name)
                for _ in range(augment_times):
                    emb_aug = get_embedding(img_path, augment=True)
                    if emb_aug is not None:
                        X.append(emb_aug)
                        y.append(person_name)
    return np.array(X), np.array(y)

print("\n[Langkah 3] Mengekstrak fitur dari dataset training...")
X_train, y_train = load_dataset(output_train)

if len(X_train) == 0:
    print("[ERROR] Tidak ada wajah yang terdeteksi di dataset training. Proses dihentikan.")
    exit()

print("\n[Langkah 4] Melatih model classifier...")
label_encoder = LabelEncoder()
y_train_enc = label_encoder.fit_transform(y_train)

num_classes = len(label_encoder.classes_)
print(f"  - Ditemukan {num_classes} kelas unik dalam dataset training.")
if num_classes < 2:
    print("\n[ERROR] Proses training membutuhkan minimal 2 kelas (orang) yang berbeda. Proses dihentikan.")
    exit()

clf = SVC(kernel='linear', probability=True)
clf.fit(X_train, y_train_enc)

with open('face_classifier.pkl', 'wb') as f:
    pickle.dump(clf, f)
print("  - Model classifier berhasil disimpan ke face_classifier.pkl")

with open('label_encoder.pkl', 'wb') as f:
    pickle.dump(label_encoder, f)
print("  - Label encoder berhasil disimpan ke label_encoder.pkl")

print("\n--- [Proses Training Selesai] ---")